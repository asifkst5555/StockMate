<?php

namespace Tests\Unit;

use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class MultiPricePhase1FoundationTest extends TestCase
{
    protected function tearDown(): void
    {
        Auth::logout();
        parent::tearDown();
    }

    /** @test */
    public function product_model_supports_four_price_fields_and_casts(): void
    {
        $product = new Product([
            'product_cost' => '100.50',
            'product_price' => '150.75',
            'showroom_price' => '140.25',
            'wholesale_price' => '125.00',
        ]);

        $fillable = $product->getFillable();
        $this->assertContains('product_cost', $fillable);
        $this->assertContains('product_price', $fillable);
        $this->assertContains('showroom_price', $fillable);
        $this->assertContains('wholesale_price', $fillable);

        $this->assertSame(100.5, $product->product_cost);
        $this->assertSame(150.75, $product->product_price);
        $this->assertSame(140.25, $product->showroom_price);
        $this->assertSame(125.0, $product->wholesale_price);

        // Two-price backward compatibility (nullable showroom & wholesale)
        $legacyProduct = new Product([
            'product_cost' => 80,
            'product_price' => 120,
        ]);
        $this->assertNull($legacyProduct->showroom_price);
        $this->assertNull($legacyProduct->wholesale_price);
    }

    /** @test */
    public function sale_item_model_supports_price_type_and_product_cost_snapshot(): void
    {
        $this->assertSame('mrp', SaleItem::PRICE_TYPE_MRP);
        $this->assertSame('showroom', SaleItem::PRICE_TYPE_SHOWROOM);
        $this->assertSame('wholesale', SaleItem::PRICE_TYPE_WHOLESALE);
        $this->assertSame(['mrp', 'showroom', 'wholesale'], SaleItem::VALID_PRICE_TYPES);

        $item = new SaleItem([
            'product_id' => 1,
            'price_type' => 'wholesale',
            'product_price' => '125.00',
            'product_cost' => '100.50',
        ]);

        $fillable = $item->getFillable();
        $this->assertContains('price_type', $fillable);
        $this->assertContains('product_cost', $fillable);
        $this->assertSame('wholesale', $item->price_type);
        $this->assertSame(125.0, $item->product_price);
        $this->assertSame(100.5, $item->product_cost);
    }

    /** @test */
    public function validation_rules_allow_two_price_and_four_price_payloads_and_reject_negative_prices(): void
    {
        $baseRules = [
            'product_cost' => 'required|numeric|min:0',
            'product_price' => 'required|numeric|min:0',
            'showroom_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
        ];

        // 2-price payload passes
        $v1 = Validator::make([
            'product_cost' => 50,
            'product_price' => 100,
        ], $baseRules);
        $this->assertTrue($v1->passes());

        // 4-price payload with decimals passes
        $v2 = Validator::make([
            'product_cost' => 50.25,
            'product_price' => 100.50,
            'showroom_price' => 95.00,
            'wholesale_price' => 85.75,
        ], $baseRules);
        $this->assertTrue($v2->passes());

        // Negative showroom_price or wholesale_price rejected
        $v3 = Validator::make([
            'product_cost' => 50,
            'product_price' => 100,
            'showroom_price' => -1,
            'wholesale_price' => 'abc',
        ], $baseRules);
        $this->assertTrue($v3->fails());
        $this->assertArrayHasKey('showroom_price', $v3->errors()->toArray());
        $this->assertArrayHasKey('wholesale_price', $v3->errors()->toArray());

        // DynamicFormFieldRegistry includes optional showroom_price & wholesale_price
        $formDef = DynamicFormFieldRegistry::getFormDefinition('product');
        $fields = $formDef['fields'] ?? [];
        $this->assertArrayHasKey('showroom_price', $fields);
        $this->assertArrayHasKey('wholesale_price', $fields);
        $this->assertFalse($fields['showroom_price']['default_required']);
        $this->assertFalse($fields['wholesale_price']['default_required']);
    }

    /** @test */
    public function migration_up_and_down_are_additive_and_rollback_safe(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Migration up/down unit test requires isolated SQLite pre-migration schema.');
        }

        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('products');

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('product_cost');
            $table->double('product_price');
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->nullable();
            $table->timestamps();
        });

        // Seed legacy 2-price product & sale_item before migration
        DB::table('products')->insert([
            'name' => 'Legacy Item',
            'product_cost' => 40,
            'product_price' => 75,
        ]);
        DB::table('sale_items')->insert([
            'sale_id' => 1,
            'product_id' => 1,
            'product_price' => 75,
        ]);

        $migration = require database_path('migrations/2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items.php');

        // Run up()
        $migration->up();

        $this->assertTrue(Schema::hasColumn('products', 'showroom_price'));
        $this->assertTrue(Schema::hasColumn('products', 'wholesale_price'));
        $this->assertTrue(Schema::hasColumn('sale_items', 'price_type'));
        $this->assertTrue(Schema::hasColumn('sale_items', 'product_cost'));

        // Legacy row preserved with null showroom/wholesale and null (unknown) price_type
        $legacyProduct = DB::table('products')->first();
        $this->assertNull($legacyProduct->showroom_price);
        $this->assertNull($legacyProduct->wholesale_price);
        $this->assertEquals(75, $legacyProduct->product_price);

        $legacySaleItem = DB::table('sale_items')->first();
        $this->assertNull($legacySaleItem->price_type);
        $this->assertNull($legacySaleItem->product_cost);
        $this->assertEquals(75, $legacySaleItem->product_price);

        // Idempotent second up() call does not fail
        $migration->up();

        // Run down() rollback
        $migration->down();

        $this->assertFalse(Schema::hasColumn('products', 'showroom_price'));
        $this->assertFalse(Schema::hasColumn('products', 'wholesale_price'));
        $this->assertFalse(Schema::hasColumn('sale_items', 'price_type'));
        $this->assertFalse(Schema::hasColumn('sale_items', 'product_cost'));

        // Existing columns & data remain intact after rollback
        $this->assertTrue(Schema::hasColumn('products', 'product_cost'));
        $this->assertTrue(Schema::hasColumn('products', 'product_price'));
        $this->assertEquals(75, DB::table('products')->first()->product_price);
    }

    /** @test */
    public function product_cost_rbac_blocks_cashiers_and_unauthenticated_users_but_allows_authorized_roles(): void
    {
        // 1. Unauthenticated -> denied
        Auth::logout();
        $this->assertFalse(Product::canViewProductCost());

        // 2. Cashier (manage_pos_screen + manage_sale only) -> denied
        $cashier = $this->mockUserWithAccess(roles: ['cashier'], permissions: ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);
        $this->assertFalse(Product::canViewProductCost());

        // 3. User with manage_products -> allowed
        $inventoryManager = $this->mockUserWithAccess(roles: ['staff'], permissions: ['manage_products']);
        Auth::setUser($inventoryManager);
        $this->assertTrue(Product::canViewProductCost());

        // 4. User with manage_purchase -> allowed
        $buyer = $this->mockUserWithAccess(roles: ['staff'], permissions: ['manage_purchase']);
        Auth::setUser($buyer);
        $this->assertTrue(Product::canViewProductCost());

        // 5. User with manage_reports -> allowed
        $analyst = $this->mockUserWithAccess(roles: ['staff'], permissions: ['manage_reports']);
        Auth::setUser($analyst);
        $this->assertTrue(Product::canViewProductCost());

        // 6. Admin / Super Admin -> allowed
        $admin = $this->mockUserWithAccess(roles: [Role::ADMIN], permissions: []);
        Auth::setUser($admin);
        $this->assertTrue(Product::canViewProductCost());

        $superAdmin = $this->mockUserWithAccess(roles: [Role::SUPER_ADMIN], permissions: []);
        Auth::setUser($superAdmin);
        $this->assertTrue(Product::canViewProductCost());
    }

    /** @test */
    public function sale_item_prepare_attributes_hides_product_cost_from_cashier_and_exposes_to_admin(): void
    {
        $saleItem = new SaleItem([
            'product_id' => 10,
            'price_type' => SaleItem::PRICE_TYPE_SHOWROOM,
            'product_price' => 200,
            'product_cost' => 120,
            'net_unit_price' => 200,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'quantity' => 2,
            'sub_total' => 400,
        ]);
        $saleItem->setRawAttributes(array_merge($saleItem->getAttributes(), ['sale_unit' => 0]), true);

        // Cashier sees selling price & price_type, NOT product_cost
        Auth::setUser($this->mockUserWithAccess(roles: ['cashier'], permissions: ['manage_pos_screen', 'manage_sale']));
        $cashierPayload = $saleItem->prepareAttributes();
        $this->assertSame('showroom', $cashierPayload['price_type']);
        $this->assertSame(200.0, $cashierPayload['product_price']);
        $this->assertArrayNotHasKey('product_cost', $cashierPayload);

        // Admin sees product_cost
        Auth::setUser($this->mockUserWithAccess(roles: [Role::ADMIN], permissions: []));
        $adminPayload = $saleItem->prepareAttributes();
        $this->assertSame(120.0, $adminPayload['product_cost']);

        // Legacy sale item with null price_type & null product_cost preserves nulls
        $legacyItem = new SaleItem([
            'product_id' => 10,
            'price_type' => null,
            'product_price' => 150,
            'product_cost' => null,
            'net_unit_price' => 150,
            'quantity' => 1,
            'sub_total' => 150,
        ]);
        $legacyItem->setRawAttributes(array_merge($legacyItem->getAttributes(), ['sale_unit' => 0]), true);
        $legacyPayload = $legacyItem->prepareAttributes();
        $this->assertNull($legacyPayload['price_type']);
        $this->assertNull($legacyPayload['product_cost']);
    }

    /** @test */
    public function new_checkout_explicitly_saves_mrp_price_type_and_product_cost_snapshot(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::dropIfExists('products');
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->double('product_cost');
                $table->double('product_price');
                $table->timestamps();
            });
        }
        DB::table('products')->insert([
            'id' => 42,
            'name' => 'Retail Item',
            'product_cost' => 85.5,
            'product_price' => 130.0,
        ]);

        $cashier = $this->mockUserWithAccess(roles: ['cashier'], permissions: ['manage_pos_screen', 'manage_sale']);
        $cashier->tenant_id = 'tenant_test_1';
        Auth::setUser($cashier);

        $product = new Product([
            'tenant_id' => 'tenant_test_1',
            'product_cost' => 85.5,
            'product_price' => 130.0,
        ]);
        $product->id = 42;

        $repo = new class extends \App\Repositories\SaleRepository {
            public function __construct()
            {
            }
        };

        $prepared = $repo->calculationSaleItems([
            'product_id' => 42,
            'quantity' => 2,
            'discount_type' => \App\Models\Sale::FIXED,
            'discount_value' => 0,
            'tax_type' => \App\Models\Sale::EXCLUSIVE,
            'tax_value' => 0,
        ], $product);

        $this->assertSame(SaleItem::PRICE_TYPE_MRP, $prepared['price_type']);
        $this->assertSame(85.5, $prepared['product_cost']);
        $this->assertSame(130.0, $prepared['product_price']);
    }

    /** @test */
    public function product_prepare_attributes_hides_product_cost_from_cashier_and_includes_selling_tiers(): void
    {
        $product = new class extends Product {
            public function getImageUrlAttribute()
            {
                return '';
            }

            public function getBarcodeImageUrlAttribute(): string
            {
                return '';
            }

            public function getProductUnitName()
            {
                return 'pc';
            }

            public function getPurchaseUnitName()
            {
                return 'pc';
            }

            public function getSaleUnitName()
            {
                return 'pc';
            }

            public function warehouse($id)
            {
                return [];
            }

            public function inStock($id)
            {
                return 10;
            }
        };

        $product->id = 1;
        $product->name = 'Test Multi-Price Item';
        $product->code = 'TMP-001';
        $product->product_code = 'TMP-001';
        $product->main_product_id = 1;
        $product->product_category_id = 1;
        $product->brand_id = 1;
        $product->product_cost = 90.0;
        $product->product_price = 150.0;
        $product->showroom_price = 140.0;
        $product->wholesale_price = 120.0;
        $product->setRelation('variationProduct', null);
        $product->setRelation('mainProduct', new MainProduct());
        $product->setRelation('productCategory', new ProductCategory(['name' => 'Cat']));
        $product->setRelation('brand', null);
        $product->setRelation('stock', null);

        // Cashier sees all 3 selling tiers, NOT product_cost
        Auth::setUser($this->mockUserWithAccess(roles: ['cashier'], permissions: ['manage_pos_screen', 'manage_sale']));
        $cashierAttrs = $product->prepareAttributes();
        $this->assertSame(150.0, $cashierAttrs['product_price']);
        $this->assertSame(140.0, $cashierAttrs['showroom_price']);
        $this->assertSame(120.0, $cashierAttrs['wholesale_price']);
        $this->assertArrayNotHasKey('product_cost', $cashierAttrs);

        // Admin sees product_cost as well
        Auth::setUser($this->mockUserWithAccess(roles: [Role::ADMIN], permissions: []));
        $adminAttrs = $product->prepareAttributes();
        $this->assertSame(90.0, $adminAttrs['product_cost']);
        $this->assertSame(140.0, $adminAttrs['showroom_price']);
        $this->assertSame(120.0, $adminAttrs['wholesale_price']);
    }

    private function mockUserWithAccess(array $roles, array $permissions): User
    {
        $user = new class extends User {
            public array $mockRoles = [];
            public array $mockPermissions = [];

            public function hasRole($roles, string $guard = null): bool
            {
                foreach ((array) $roles as $role) {
                    if (in_array($role, $this->mockRoles, true)) {
                        return true;
                    }
                }

                return false;
            }

            public function can($abilities, $arguments = []): bool
            {
                return in_array((string) $abilities, $this->mockPermissions, true);
            }

            public function resolveEffectiveRoleCached(): array
            {
                return [
                    'role' => null,
                    'role_names' => $this->mockRoles,
                    'permissions' => collect(),
                    'permission_names' => $this->mockPermissions,
                    'has_role' => ! empty($this->mockRoles),
                    'role_status' => ! empty($this->mockRoles) ? 'active' : 'pending',
                    'block_reason' => ! empty($this->mockRoles) ? null : 'NO_ROLE_ASSIGNED',
                    'active_store' => null,
                    'resolved_from' => 'mock',
                ];
            }
        };

        $user->mockRoles = $roles;
        $user->mockPermissions = $permissions;

        return $user;
    }
}
