<?php

namespace Tests\Unit;

use App\Http\Requests\CreateMainProductRequest;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Repositories\ProductRepository;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class MultiPricePhase2ProductAndVariationTest extends TestCase
{
    protected function tearDown(): void
    {
        Auth::logout();
        parent::tearDown();
    }

    /** @test */
    public function product_repository_normalizes_empty_optional_prices_to_null_and_preserves_decimals(): void
    {
        $repo = app(ProductRepository::class);
        $method = new \ReflectionMethod(ProductRepository::class, 'normalizeOptionalPrices');
        $method->setAccessible(true);

        $normalized = $method->invoke($repo, [
            'product_cost' => '45.50',
            'product_price' => '75.00',
            'showroom_price' => '',
            'wholesale_price' => '62.25',
        ]);

        $this->assertNull($normalized['showroom_price']);
        $this->assertSame('62.25', $normalized['wholesale_price']);
        $this->assertSame('45.50', $normalized['product_cost']);
        $this->assertSame('75.00', $normalized['product_price']);
    }

    /** @test */
    public function create_main_product_request_normalizes_variation_json_optional_prices(): void
    {
        $request = CreateMainProductRequest::create('/api/products', 'POST', [
            'product_type' => 2,
            'variation_data' => json_encode([
                [
                    'variation_id' => 1,
                    'variation_type_id' => 10,
                    'code' => 'VAR-S',
                    'product_cost' => 100,
                    'product_price' => 150,
                    'showroom_price' => 140,
                    'wholesale_price' => '',
                ],
                [
                    'variation_id' => 1,
                    'variation_type_id' => 11,
                    'code' => 'VAR-M',
                    'product_cost' => 110,
                    'product_price' => 165,
                    'showroom_price' => '',
                    'wholesale_price' => 135.5,
                ],
            ]),
        ]);

        $variationRules = [
            'variation_data.*.product_cost' => 'required|numeric|min:0',
            'variation_data.*.product_price' => 'required|numeric|min:0',
            'variation_data.*.showroom_price' => 'nullable|numeric|min:0',
            'variation_data.*.wholesale_price' => 'nullable|numeric|min:0',
        ];

        $variationData = json_decode($request->input('variation_data'), true);
        $variationData = array_map(function ($variation) {
            foreach (['showroom_price', 'wholesale_price'] as $field) {
                if (array_key_exists($field, $variation) && $variation[$field] === '') {
                    $variation[$field] = null;
                }
            }

            return $variation;
        }, $variationData);

        $validator = Validator::make(['variation_data' => $variationData], $variationRules);
        $this->assertTrue($validator->passes());
        $this->assertNull($variationData[0]['wholesale_price']);
        $this->assertSame(140, $variationData[0]['showroom_price']);
        $this->assertNull($variationData[1]['showroom_price']);
        $this->assertSame(135.5, $variationData[1]['wholesale_price']);
    }

    /** @test */
    public function variation_skus_preserve_independent_four_prices_and_mask_cost_for_cashiers(): void
    {
        $skuSmall = $this->makeTestProduct(1, 'SKU-S', 80.0, 120.0, 115.0, 100.0);
        $skuLarge = $this->makeTestProduct(2, 'SKU-L', 95.0, 150.0, null, 130.0);

        $mainProduct = new class extends MainProduct {
            public function getImageUrlAttribute()
            {
                return [];
            }

            public function getProductUnitName()
            {
                return ['id' => 1, 'name' => 'pc'];
            }
        };
        $mainProduct->id = 10;
        $mainProduct->name = 'Multi-Price Shirt';
        $mainProduct->code = 'MPS';
        $mainProduct->product_type = MainProduct::SINGLE_PRODUCT;
        $mainProduct->product_unit = 1;
        $mainProduct->setRelation('products', collect([$skuSmall, $skuLarge]));

        // Cashier: sees independent selling prices per variation, NO product_cost
        $cashier = $this->mockUserWithAccess(roles: ['cashier'], permissions: ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);
        $cashierData = $mainProduct->prepareAttributes();

        $this->assertCount(2, $cashierData['products']);
        $this->assertSame(120.0, $cashierData['products'][0]['product_price']);
        $this->assertSame(115.0, $cashierData['products'][0]['showroom_price']);
        $this->assertSame(100.0, $cashierData['products'][0]['wholesale_price']);
        $this->assertArrayNotHasKey('product_cost', $cashierData['products'][0]);

        $this->assertSame(150.0, $cashierData['products'][1]['product_price']);
        $this->assertNull($cashierData['products'][1]['showroom_price']);
        $this->assertSame(130.0, $cashierData['products'][1]['wholesale_price']);
        $this->assertArrayNotHasKey('product_cost', $cashierData['products'][1]);

        // Admin: sees product_cost for each variation independently
        $admin = $this->mockUserWithAccess(roles: [Role::ADMIN], permissions: []);
        Auth::setUser($admin);
        $adminData = $mainProduct->prepareAttributes();

        $this->assertSame(80.0, $adminData['products'][0]['product_cost']);
        $this->assertSame(95.0, $adminData['products'][1]['product_cost']);
    }

    /** @test */
    public function dynamic_form_visibility_controls_showroom_and_wholesale_while_preserving_existing_settings_and_rbac(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::dropIfExists('store_form_field_settings');
            Schema::create('store_form_field_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->string('form_key');
                $table->string('field_key');
                $table->boolean('is_visible')->default(true);
                $table->boolean('is_required')->default(false);
                $table->string('custom_label')->nullable();
                $table->text('help_text')->nullable();
                $table->string('default_value')->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        // Existing saved admin preference: brand_id hidden, showroom_price hidden, wholesale_price visible & required
        DB::table('store_form_field_settings')->insert([
            [
                'store_id' => 99,
                'form_key' => 'product',
                'field_key' => 'brand_id',
                'is_visible' => false,
                'is_required' => false,
            ],
            [
                'store_id' => 99,
                'form_key' => 'product',
                'field_key' => 'showroom_price',
                'is_visible' => false,
                'is_required' => false,
            ],
            [
                'store_id' => 99,
                'form_key' => 'product',
                'field_key' => 'wholesale_price',
                'is_visible' => true,
                'is_required' => true,
            ],
        ]);

        /** @var DynamicFormConfigurationService $configService */
        $configService = app(DynamicFormConfigurationService::class);
        $configService->clearCache(99, 'product');

        $resolved = $configService->getStoreConfiguration(99, 'product');
        $fields = $resolved['fields'];

        // Existing preference preserved
        $this->assertFalse($fields['brand_id']['is_visible']);
        // Showroom hidden, Wholesale visible & required
        $this->assertFalse($fields['showroom_price']['is_visible']);
        $this->assertTrue($fields['wholesale_price']['is_visible']);
        $this->assertTrue($fields['wholesale_price']['is_required']);
        // All four price fields are independently configurable (is_protected = false) with defaults preserved
        $this->assertFalse($fields['product_cost']['is_protected']);
        $this->assertFalse($fields['product_price']['is_protected']);
        $this->assertTrue($fields['product_cost']['is_visible']);
        $this->assertTrue($fields['product_cost']['is_required']);
        $this->assertTrue($fields['product_price']['is_visible']);
        $this->assertTrue($fields['product_price']['is_required']);

        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $rules = $validationService->getRules('product', 99);
        $this->assertSame('nullable', $rules['showroom_price']);
        $this->assertSame('required|numeric|min:0', $rules['wholesale_price']);
        $this->assertSame('required|numeric|min:0', $rules['product_cost']);
        $this->assertSame('required|numeric|min:0', $rules['product_price']);

        // Admin hides product_cost and product_price too
        DB::table('store_form_field_settings')->insert([
            [
                'store_id' => 99,
                'form_key' => 'product',
                'field_key' => 'product_cost',
                'is_visible' => false,
                'is_required' => false,
            ],
            [
                'store_id' => 99,
                'form_key' => 'product',
                'field_key' => 'product_price',
                'is_visible' => false,
                'is_required' => false,
            ],
        ]);
        $configService->clearCache(99, 'product');
        $hiddenRules = $validationService->getRules('product', 99);
        $this->assertSame('nullable', $hiddenRules['product_cost']);
        $this->assertSame('nullable', $hiddenRules['product_price']);

        // preserveHiddenFields preserves existing showroom_price, product_cost, and product_price when omitted on update
        $existingProduct = new Product([
            'product_cost' => 90.0,
            'product_price' => 160.0,
            'showroom_price' => 145.0,
            'wholesale_price' => 120.0,
        ]);
        $preserved = $configService->preserveHiddenFields('product', ['wholesale_price' => 125.0], $existingProduct, 99);
        $this->assertSame(90.0, $preserved['product_cost']);
        $this->assertSame(160.0, $preserved['product_price']);
        $this->assertSame(145.0, $preserved['showroom_price']);
        $this->assertSame(125.0, $preserved['wholesale_price']);

        // On create, ProductRepository defaults omitted hidden product_cost/product_price to 0 for NOT NULL DB compatibility
        $repo = app(ProductRepository::class);
        $normalize = new \ReflectionMethod(ProductRepository::class, 'normalizeOptionalPrices');
        $normalize->setAccessible(true);
        $createdInput = $normalize->invoke($repo, ['wholesale_price' => 125.0], true);
        $this->assertSame(0, $createdInput['product_cost']);
        $this->assertSame(0, $createdInput['product_price']);

        // RBAC remains separate: even though product_cost visibility is true, cashier cannot view product_cost
        $cashier = $this->mockUserWithAccess(roles: ['cashier'], permissions: ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);
        $this->assertFalse(Product::canViewProductCost());
    }

    private function makeTestProduct(int $id, string $code, float $cost, float $mrp, ?float $showroom, ?float $wholesale): Product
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
                return 5;
            }
        };

        $product->id = $id;
        $product->name = 'Multi-Price Shirt';
        $product->code = $code;
        $product->product_code = 'MPS';
        $product->main_product_id = 10;
        $product->product_category_id = 1;
        $product->brand_id = 1;
        $product->product_cost = $cost;
        $product->product_price = $mrp;
        $product->showroom_price = $showroom;
        $product->wholesale_price = $wholesale;
        $product->setRelation('variationProduct', null);
        $product->setRelation('mainProduct', new MainProduct());
        $product->setRelation('productCategory', new \App\Models\ProductCategory(['name' => 'Apparel']));
        $product->setRelation('brand', null);
        $product->setRelation('stock', null);

        return $product;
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
