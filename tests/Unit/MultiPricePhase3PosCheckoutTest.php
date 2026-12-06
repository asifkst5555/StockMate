<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Repositories\SaleRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class MultiPricePhase3PosCheckoutTest extends TestCase
{
    private SaleRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            Schema::dropIfExists('products');
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->string('name');
                $table->double('product_cost');
                $table->double('product_price');
                $table->double('showroom_price')->nullable();
                $table->double('wholesale_price')->nullable();
                $table->timestamps();
            });
        }

        DB::table('products')->insert([
            [
                'id' => 1,
                'tenant_id' => 'tenant_a',
                'name' => 'Full Multi-Price Item',
                'product_cost' => 60.0,
                'product_price' => 120.0,
                'showroom_price' => 110.0,
                'wholesale_price' => 95.0,
            ],
            [
                'id' => 2,
                'tenant_id' => 'tenant_a',
                'name' => 'Variation SKU B',
                'product_cost' => 70.0,
                'product_price' => 140.0,
                'showroom_price' => null,
                'wholesale_price' => 115.0,
            ],
            [
                'id' => 3,
                'tenant_id' => 'tenant_a',
                'name' => 'MRP Only Legacy Item',
                'product_cost' => 40.0,
                'product_price' => 80.0,
                'showroom_price' => null,
                'wholesale_price' => null,
            ],
            [
                'id' => 4,
                'tenant_id' => 'tenant_b',
                'name' => 'Foreign Tenant Item',
                'product_cost' => 50.0,
                'product_price' => 100.0,
                'showroom_price' => 90.0,
                'wholesale_price' => 80.0,
            ],
        ]);

        $this->repo = new class extends SaleRepository {
            public function __construct()
            {
            }
        };
    }

    protected function tearDown(): void
    {
        Auth::logout();
        parent::tearDown();
    }

    /** @test */
    public function cashier_can_checkout_with_mrp_showroom_wholesale_and_legacy_default(): void
    {
        $cashier = $this->mockUser('tenant_a', ['cashier'], ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);

        $p1 = Product::find(1);
        $p2 = Product::find(2);

        // 1. Explicit MRP
        $mrpItem = $this->repo->calculationSaleItems($this->baseSaleItem(1, 'mrp'), $p1);
        $this->assertSame('mrp', $mrpItem['price_type']);
        $this->assertSame(120.0, $mrpItem['product_price']);
        $this->assertSame(60.0, $mrpItem['product_cost']);
        $this->assertSame(240.0, $mrpItem['sub_total']);

        // 2. Showroom
        $showroomItem = $this->repo->calculationSaleItems($this->baseSaleItem(1, 'showroom'), $p1);
        $this->assertSame('showroom', $showroomItem['price_type']);
        $this->assertSame(110.0, $showroomItem['product_price']);
        $this->assertSame(60.0, $showroomItem['product_cost']);
        $this->assertSame(220.0, $showroomItem['sub_total']);

        // 3. Wholesale on variation SKU 2 (different SKU prices)
        $wholesaleItem = $this->repo->calculationSaleItems($this->baseSaleItem(2, 'wholesale'), $p2);
        $this->assertSame('wholesale', $wholesaleItem['price_type']);
        $this->assertSame(115.0, $wholesaleItem['product_price']);
        $this->assertSame(70.0, $wholesaleItem['product_cost']);
        $this->assertSame(230.0, $wholesaleItem['sub_total']);

        // 4. Legacy request without price_type defaults to MRP
        $legacyItem = $this->repo->calculationSaleItems($this->baseSaleItem(1, null), $p1);
        $this->assertSame('mrp', $legacyItem['price_type']);
        $this->assertSame(120.0, $legacyItem['product_price']);
    }

    /** @test */
    public function unconfigured_showroom_or_wholesale_is_rejected_without_silent_fallback(): void
    {
        $cashier = $this->mockUser('tenant_a', ['cashier'], ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);

        $legacyProduct = Product::find(3);

        try {
            $this->repo->calculationSaleItems($this->baseSaleItem(3, 'showroom'), $legacyProduct);
            $this->fail('Expected UnprocessableEntityHttpException for unconfigured showroom_price');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('Showroom price is not configured', $e->getMessage());
        }

        try {
            $this->repo->calculationSaleItems($this->baseSaleItem(3, 'wholesale'), $legacyProduct);
            $this->fail('Expected UnprocessableEntityHttpException for unconfigured wholesale_price');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('Wholesale price is not configured', $e->getMessage());
        }
    }

    /** @test */
    public function invalid_price_type_is_rejected(): void
    {
        $cashier = $this->mockUser('tenant_a', ['cashier'], ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->repo->calculationSaleItems($this->baseSaleItem(1, 'vip'), Product::find(1));
    }

    /** @test */
    public function cashier_cannot_tamper_with_unit_price_on_any_tier_but_authorized_admin_can_override(): void
    {
        $cashier = $this->mockUser('tenant_a', ['cashier'], ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);

        $p1 = Product::find(1);

        // Cashier tampers with showroom unit price
        $tampered = $this->baseSaleItem(1, 'showroom');
        $tampered['product_price'] = 1.00;
        try {
            $this->repo->calculationSaleItems($tampered, $p1);
            $this->fail('Expected Unauthorized product price override.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame('Unauthorized product price override.', $e->getMessage());
        }

        // Authorized user with manage_products can apply custom override
        $manager = $this->mockUser('tenant_a', ['manager'], ['manage_products', 'manage_sale']);
        Auth::setUser($manager);
        $overridden = $this->repo->calculationSaleItems($tampered, $p1);
        $this->assertSame(1.0, $overridden['product_price']);
        $this->assertSame('showroom', $overridden['price_type']);
        $this->assertSame(60.0, $overridden['product_cost']);
    }

    /** @test */
    public function tenant_isolation_blocks_foreign_tenant_product_pricing(): void
    {
        $cashierA = $this->mockUser('tenant_a', ['cashier'], ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashierA);

        $foreignProduct = Product::find(4);
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->repo->calculationSaleItems($this->baseSaleItem(4, 'wholesale'), $foreignProduct);
    }

    /** @test */
    public function discount_and_tax_recalculate_accurately_with_selected_price_tier(): void
    {
        $cashier = $this->mockUser('tenant_a', ['cashier'], ['manage_pos_screen', 'manage_sale']);
        Auth::setUser($cashier);

        $p1 = Product::find(1); // wholesale = 95.0
        $item = $this->baseSaleItem(1, 'wholesale');
        $item['quantity'] = 2;
        $item['discount_type'] = Sale::PERCENTAGE;
        $item['discount_value'] = 10; // 10% of 95 = 9.5 -> net 85.5
        $item['tax_type'] = Sale::EXCLUSIVE;
        $item['tax_value'] = 10; // 10% of 85.5 = 8.55 -> unit 94.05 * 2 = 188.1

        $calculated = $this->repo->calculationSaleItems($item, $p1);
        $this->assertSame(95.0, $calculated['product_price']);
        $this->assertEqualsWithDelta(19.0, $calculated['discount_amount'], 0.01);
        $this->assertEqualsWithDelta(17.1, $calculated['tax_amount'], 0.01);
        $this->assertEqualsWithDelta(188.1, $calculated['sub_total'], 0.01);
    }

    private function baseSaleItem(int $productId, ?string $priceType): array
    {
        $payload = [
            'product_id' => $productId,
            'quantity' => 2,
            'discount_type' => Sale::FIXED,
            'discount_value' => 0,
            'tax_type' => Sale::EXCLUSIVE,
            'tax_value' => 0,
        ];
        if ($priceType !== null) {
            $payload['price_type'] = $priceType;
        }

        return $payload;
    }

    private function mockUser(string $tenantId, array $roles, array $permissions): User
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
        };

        $user->tenant_id = $tenantId;
        $user->mockRoles = $roles;
        $user->mockPermissions = $permissions;

        return $user;
    }
}
