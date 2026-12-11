<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class QuoteVersionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        Permission::findOrCreate('Autorizar ordenes de venta', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_new_version_keeps_authorization_from_previous_version(): void
    {
        [$quote, $product, $authorizer] = $this->makeQuoteContext();
        $authorizedAt = now()->subDays(3)->startOfSecond();

        $quote->update([
            'authorized_by_user_id' => $authorizer->id,
            'authorized_at' => $authorizedAt,
        ]);

        $this->actingAs(User::factory()->create())
            ->put(route('quotes.update', $quote), $this->payload($quote, $product))
            ->assertSessionHasNoErrors();

        $newVersion = Quote::where('root_quote_id', $quote->root_quote_id)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertTrue($newVersion->authorized_at->equalTo($authorizedAt));
        $this->assertSame($authorizer->id, $newVersion->authorized_by_user_id);
    }

    public function test_new_version_stays_pending_when_never_authorized(): void
    {
        [$quote, $product] = $this->makeQuoteContext();

        $this->actingAs(User::factory()->create())
            ->put(route('quotes.update', $quote), $this->payload($quote, $product))
            ->assertSessionHasNoErrors();

        $newVersion = Quote::where('root_quote_id', $quote->root_quote_id)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertNull($newVersion->authorized_at);
        $this->assertNull($newVersion->authorized_by_user_id);
    }

    /**
     * @return array{0: Quote, 1: Product, 2: User}
     */
    private function makeQuoteContext(): array
    {
        $creator = User::factory()->create();
        $authorizer = User::factory()->create();

        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Prospecto',
        ]);

        $brand = Brand::create(['name' => 'Marca de prueba']);

        $product = Product::create([
            'name' => 'Producto de prueba',
            'product_type' => 'Producto',
            'code' => 'QUOTE-AUTH-TEST-' . uniqid(),
            'brand_id' => $brand->id,
            'measure_unit' => 'pz',
            'base_price' => 100,
            'cost' => 50,
        ]);

        $quote = Quote::create([
            'receiver' => 'Ing. Cliente de prueba',
            'department' => 'Compras',
            'currency' => 'MXN',
            'freight_option' => 'Por cuenta del cliente',
            'freight_cost' => 0,
            'first_production_days' => '15',
            'branch_id' => $branch->id,
            'user_id' => $creator->id,
            'version' => 1,
            'is_active' => true,
        ]);

        $quote->update(['root_quote_id' => $quote->id]);

        $quote->quoteProducts()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'customer_approval_status' => 'Aprobado',
        ]);

        return [$quote, $product, $authorizer];
    }

    private function payload(Quote $quote, Product $product): array
    {
        return [
            'branch_id' => $quote->branch_id,
            'receiver' => 'Ing. Cliente de prueba',
            'department' => 'Compras',
            'currency' => 'MXN',
            'freight_option' => 'Por cuenta del cliente',
            'freight_cost' => 0,
            'first_production_days' => '15',
            'products' => [
                [
                    'id' => $product->id,
                    'is_custom' => false,
                    'is_restock' => true,
                    'quantity' => 1,
                    'unit_price' => 10,
                    'has_low_price' => false,
                ],
            ],
        ];
    }
}
