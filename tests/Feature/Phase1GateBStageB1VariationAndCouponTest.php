<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\CouponCode;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1GateBStageB1VariationAndCouponTest extends TestCase
{
    private string $tenantA = 'b1_tenant_a';
    private string $tenantB = 'b1_tenant_b';
    private User $adminA;
    private User $adminB;
    private Product $productA1;
    private Product $productA2;
    private Product $productB1;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->fail('Gate B Stage B1 tests must run strictly against isolated SQLite :memory:.');
        }

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
        ]);

        $this->buildSqliteSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedFixtures();
    }

    private function buildSqliteSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->text('data')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('language')->default('en');
            $t->integer('status')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        Schema::create('user_stores', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('store_id');
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('product_price', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('variations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('variation_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('variation_id');
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->unsignedBigInteger('variation_type_id')->nullable();
            $t->timestamps();
        });
        Schema::create('coupon_codes', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->unique();
            $t->date('start_date');
            $t->date('end_date');
            $t->integer('how_many_time_can_use');
            $t->integer('discount_type');
            $t->double('discount');
            $t->integer('how_many_time_used')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('coupon_product', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('coupon_code_id');
            $t->unsignedBigInteger('product_id');
        });
    }

    private function seedFixtures(): void
    {
        $suffix = Str::lower(Str::random(6));

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'store_id' => '2', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $adminRole = Role::withoutGlobalScopes()->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
        ]);

        $permNames = [
            'view_variations',
            'create_variations',
            'edit_variations',
            'delete_variations',
            'manage_variations',
            'manage_sale',
            'manage_pos_screen',
        ];
        foreach ($permNames as $permName) {
            $perm = Permission::create([
                'name' => $permName,
                'display_name' => $permName,
                'guard_name' => 'web',
            ]);
            $adminRole->givePermissionTo($perm);
        }

        $this->adminA = User::withoutGlobalScopes()->create([
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => "admin.a.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::withoutGlobalScopes()->create([
            'first_name' => 'Admin',
            'last_name' => 'B',
            'email' => "admin.b.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantB,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($adminRole);

        $storeA = Store::create([
            'name' => 'Store A',
            'tenant_id' => $this->tenantA,
            'user_id' => $this->adminA->id,
            'status' => 1,
        ]);
        $storeB = Store::create([
            'name' => 'Store B',
            'tenant_id' => $this->tenantB,
            'user_id' => $this->adminB->id,
            'status' => 1,
        ]);
        DB::table('user_stores')->insert([
            ['user_id' => $this->adminA->id, 'store_id' => $storeA->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->adminB->id, 'store_id' => $storeB->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->productA1 = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Prod A1',
            'code' => "PA1_{$suffix}",
            'product_cost' => 10,
            'product_price' => 20,
        ]);
        $this->productA2 = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Prod A2',
            'code' => "PA2_{$suffix}",
            'product_cost' => 15,
            'product_price' => 30,
        ]);
        $this->productB1 = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Prod B1',
            'code' => "PB1_{$suffix}",
            'product_cost' => 12,
            'product_price' => 25,
        ]);
    }

    // -------------------------------------------------------------------------
    // F-02: VariationType Child IDOR & Validation Regression Tests
    // -------------------------------------------------------------------------

    public function test_f02_cross_tenant_and_cross_parent_variation_type_idor_is_blocked(): void
    {
        $varA1 = Variation::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Size A']);
        $typeA1 = VariationType::create(['variation_id' => $varA1->id, 'name' => 'Small A']);

        $varA2 = Variation::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Color A']);
        $typeA2Sibling = VariationType::create(['variation_id' => $varA2->id, 'name' => 'Red Sibling']);

        $varB = Variation::withoutGlobalScopes()->create(['tenant_id' => $this->tenantB, 'name' => 'Weight B']);
        $typeB = VariationType::create(['variation_id' => $varB->id, 'name' => '1KG Foreign']);

        // 1. Tenant A cannot rename a VariationType belonging to Tenant B
        $respRenameForeign = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$varA1->id}", [
                'name' => 'Size A',
                'variation_types' => [
                    ['id' => $typeB->id, 'name' => 'Hijacked Foreign'],
                ],
            ]);
        $this->assertContains($respRenameForeign->getStatusCode(), [404, 422]);
        $this->assertSame('1KG Foreign', $typeB->fresh()->name);

        // 2. Tenant A cannot delete a VariationType belonging to Tenant B
        $respDeleteForeign = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$varA1->id}", [
                'name' => 'Size A',
                'variation_types' => [
                    ['id' => $typeA1->id, 'name' => 'Small A'],
                ],
                'deleted_variation_types' => [
                    ['id' => $typeB->id],
                ],
            ]);
        $this->assertContains($respDeleteForeign->getStatusCode(), [404, 422]);
        $this->assertNotNull($typeB->fresh());

        // 3. Same-tenant variation cannot rename or delete another variation's child
        $respCrossParentRename = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$varA1->id}", [
                'name' => 'Size A',
                'variation_types' => [
                    ['id' => $typeA2Sibling->id, 'name' => 'Stolen Sibling Name'],
                ],
            ]);
        $this->assertContains($respCrossParentRename->getStatusCode(), [404, 422]);
        $this->assertSame('Red Sibling', $typeA2Sibling->fresh()->name);

        $respCrossParentDelete = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$varA1->id}", [
                'name' => 'Size A',
                'variation_types' => [
                    ['id' => $typeA1->id, 'name' => 'Small A'],
                ],
                'deleted_variation_types' => [
                    ['id' => $typeA2Sibling->id],
                ],
            ]);
        $this->assertContains($respCrossParentDelete->getStatusCode(), [404, 422]);
        $this->assertNotNull($typeA2Sibling->fresh());

        // Direct update targeting Tenant B parent variation ID is also rejected
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$varB->id}", [
                'name' => 'Hijacked Var B',
                'variation_types' => [['id' => $typeB->id, 'name' => 'Hijacked']],
            ])
            ->assertNotFound();
        $this->assertSame('Weight B', $varB->fresh()->name);
    }

    public function test_f02_legitimate_variation_child_lifecycle_in_use_guard_and_validation(): void
    {
        // 4. Legitimate child creation (ignoring client-supplied tenant_id / archive flags)
        $createResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/variations', [
                'name' => 'Pack Size',
                'tenant_id' => $this->tenantB,
                'is_active' => false,
                'archived_at' => now()->toDateTimeString(),
                'variation_types' => [
                    ['name' => 'Small'],
                    ['name' => 'Medium'],
                ],
            ])
            ->assertStatus(201);

        $variationId = (int) $createResp->json('data.id');
        $variation = Variation::withoutGlobalScopes()->findOrFail($variationId);
        $this->assertSame($this->tenantA, $variation->tenant_id);
        $this->assertTrue((bool) $variation->is_active);
        $this->assertNull($variation->archived_at);

        $types = VariationType::where('variation_id', $variationId)->orderBy('id')->get();
        $this->assertCount(2, $types);
        $smallType = $types[0];
        $mediumType = $types[1];

        // 5 & 6. Legitimate rename, add new child, and delete unused child (keeping same parent name -> uses route param)
        $updateResp = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$variationId}", [
                'name' => 'Pack Size',
                'id' => 999999, // Untrusted body ID must not interfere with unique ignore
                'variation_types' => [
                    ['id' => $smallType->id, 'name' => 'Mini'],
                    ['name' => 'Large'],
                ],
                'deleted_variation_types' => [
                    ['id' => $mediumType->id],
                ],
            ])
            ->assertStatus(200);

        $this->assertSame('Mini', $smallType->fresh()->name);
        $this->assertNull($mediumType->fresh());
        $this->assertDatabaseHas('variation_types', [
            'variation_id' => $variationId,
            'name' => 'Large',
        ]);
        $returnedNames = array_column($updateResp->json('data.attributes.variation_types'), 'name');
        $this->assertEqualsCanonicalizing(['Mini', 'Large'], $returnedNames);

        // 7. Deleting an in-use child remains blocked
        VariationProduct::create([
            'product_id' => $this->productA1->id,
            'variation_id' => $variationId,
            'variation_type_id' => $smallType->id,
        ]);

        $inUseResp = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$variationId}", [
                'name' => 'Pack Size',
                'variation_types' => [['name' => 'XL']],
                'deleted_variation_types' => [['id' => $smallType->id]],
            ])
            ->assertStatus(422);
        $this->assertStringContainsString('already in use', (string) $inUseResp->json('message'));
        $this->assertNotNull($smallType->fresh());

        // 8. Invalid child payloads return 422 validation errors
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/variations', [
                'name' => 'Bad Types 1',
                'variation_types' => 'not-an-array',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/variations', [
                'name' => 'Bad Types 2',
                'variation_types' => [['name' => '']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/variations/{$variationId}", [
                'name' => 'Pack Size',
                'deleted_variation_types' => [['id' => 'abc']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    // -------------------------------------------------------------------------
    // F-04: CouponCode Ownership, Field Allowlist & Pivot Security Tests
    // -------------------------------------------------------------------------

    public function test_f04_coupon_cross_tenant_and_protected_field_tampering_are_blocked(): void
    {
        $couponA = CouponCode::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $this->tenantA,
            'name' => 'Tenant A Coupon',
            'code' => 'SAVEA10',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'how_many_time_can_use' => 50,
            'discount_type' => CouponCode::FIXED,
            'discount' => 10,
            'how_many_time_used' => 7,
        ]);
        $couponA->products()->sync([$this->productA1->id]);

        $couponB = CouponCode::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $this->tenantB,
            'name' => 'Tenant B Coupon',
            'code' => 'SAVEB20',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'how_many_time_can_use' => 30,
            'discount_type' => CouponCode::FIXED,
            'discount' => 20,
        ]);
        $couponB->products()->sync([$this->productB1->id]);

        // 1. Tenant A cannot update Tenant B's coupon
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/coupon-codes/{$couponB->id}", [
                'name' => 'Hijacked Coupon B',
                'code' => 'SAVEB20',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'how_many_time_can_use' => 100,
                'discount_type' => CouponCode::FIXED,
                'discount' => 99,
                'products' => [$this->productA1->id],
            ])
            ->assertNotFound();
        $this->assertSame('Tenant B Coupon', $couponB->fresh()->name);

        // 2, 3, 4, 5 on STORE: client-supplied protected fields are ignored
        $storeResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/coupon-codes', [
                'name' => 'New Promo',
                'code' => 'PROMONEW',
                'start_date' => '2026-02-01',
                'end_date' => '2026-03-01',
                'how_many_time_can_use' => 25,
                'discount_type' => CouponCode::PERCENTAGE,
                'discount' => 15,
                'products' => [$this->productA1->id],
                'tenant_id' => $this->tenantB,
                'how_many_time_used' => 24,
                'archived_at' => '2026-02-15 10:00:00',
                'archived_by' => 999,
                'archive_reason' => 'Tampered on create',
                'is_active' => false,
            ])
            ->assertStatus(201);

        $created = CouponCode::withoutGlobalScopes()->findOrFail((int) $storeResp->json('data.id'));
        $this->assertSame($this->tenantA, $created->tenant_id);
        $this->assertSame(0, (int) $created->how_many_time_used);
        $this->assertTrue((bool) $created->is_active);
        $this->assertNull($created->archived_at);
        $this->assertNull($created->archived_by);
        $this->assertNull($created->archive_reason);
        $this->assertSame(0, (int) $storeResp->json('data.attributes.how_many_time_used'));

        // 2, 3, 4, 5, 7, 8, 10 on UPDATE: protected fields remain untouched, allowed fields & pivot update cleanly
        $updateResp = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/coupon-codes/{$couponA->id}", [
                'name' => 'Tenant A Coupon Updated',
                'code' => 'SAVEA10',
                'start_date' => '2026-01-15',
                'end_date' => '2026-11-30',
                'how_many_time_can_use' => 80,
                'discount_type' => CouponCode::PERCENTAGE,
                'discount' => 12.5,
                'products' => [$this->productA2->id],
                'tenant_id' => $this->tenantB,
                'how_many_time_used' => 0,
                'archived_at' => '2026-05-01 00:00:00',
                'archived_by' => 888,
                'archive_reason' => 'Malicious archive tamper',
                'is_active' => false,
            ])
            ->assertStatus(200);

        $freshA = CouponCode::withoutGlobalScopes()->findOrFail($couponA->id);
        $this->assertSame($this->tenantA, $freshA->tenant_id);
        $this->assertSame(7, (int) $freshA->how_many_time_used);
        $this->assertTrue((bool) $freshA->is_active);
        $this->assertNull($freshA->archived_at);
        $this->assertNull($freshA->archived_by);
        $this->assertNull($freshA->archive_reason);
        $this->assertSame('Tenant A Coupon Updated', $freshA->name);
        $this->assertSame(80, (int) $freshA->how_many_time_can_use);
        $this->assertSame([$this->productA2->id], $freshA->products()->pluck('products.id')->all());

        // Response resource reflects freshly persisted state
        $this->assertSame('Tenant A Coupon Updated', $updateResp->json('data.attributes.name'));
        $this->assertSame(7, (int) $updateResp->json('data.attributes.how_many_time_used'));
        $this->assertSame([$this->productA2->id], array_column($updateResp->json('data.attributes.products'), 'id'));
    }

    public function test_f04_cross_tenant_product_attachment_and_duplicate_code_validation(): void
    {
        $couponA = CouponCode::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $this->tenantA,
            'name' => 'Alpha Coupon',
            'code' => 'ALPHA10',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'how_many_time_can_use' => 10,
            'discount_type' => CouponCode::FIXED,
            'discount' => 10,
        ]);
        $couponA->products()->sync([$this->productA1->id]);

        CouponCode::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $this->tenantB,
            'name' => 'Foreign Coupon',
            'code' => 'FOREIGN50',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'how_many_time_can_use' => 10,
            'discount_type' => CouponCode::FIXED,
            'discount' => 50,
        ]);

        // 9. Cross-tenant product attachment rejected on store and update
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/coupon-codes', [
                'name' => 'Cross Product Store',
                'code' => 'XPROD1',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'how_many_time_can_use' => 5,
                'discount_type' => CouponCode::FIXED,
                'discount' => 5,
                'products' => [$this->productB1->id],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/coupon-codes/{$couponA->id}", [
                'name' => 'Alpha Coupon',
                'code' => 'ALPHA10',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'how_many_time_can_use' => 10,
                'discount_type' => CouponCode::FIXED,
                'discount' => 10,
                'products' => [$this->productB1->id],
            ])
            ->assertStatus(422);
        $this->assertSame([$this->productA1->id], $couponA->fresh()->products()->pluck('products.id')->all());

        // 11. Global coupon code uniqueness remains intact
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/coupon-codes', [
                'name' => 'Dup Coupon',
                'code' => 'FOREIGN50',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'how_many_time_can_use' => 5,
                'discount_type' => CouponCode::FIXED,
                'discount' => 5,
                'products' => [$this->productA1->id],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/coupon-codes/{$couponA->id}", [
                'name' => 'Alpha Coupon',
                'code' => 'FOREIGN50',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'how_many_time_can_use' => 10,
                'discount_type' => CouponCode::FIXED,
                'discount' => 10,
                'products' => [$this->productA1->id],
            ])
            ->assertStatus(422);
    }
}
