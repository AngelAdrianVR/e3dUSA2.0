<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class QuoteLowPriceEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Storage::fake('public');

        Permission::findOrCreate('Autorizar ordenes de venta', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_low_price_quote_requires_photo_evidence(): void
    {
        [$user, $branch, $product] = $this->makeQuoteContext();

        $payload = $this->payload($branch, $product);
        $payload['products'][0]['has_low_price'] = true;
        $payload['products'][0]['low_price_reason'] = 'Precio autorizado por dirección.';

        $this->actingAs($user)
            ->post(route('quotes.store'), $payload)
            ->assertSessionHasErrors(['products.0.low_price_evidence']);

        $this->assertDatabaseCount('quotes', 0);

        $payload['products'][0]['low_price_evidence'] = UploadedFile::fake()
            ->createWithContent('evidencia.png', base64_decode(self::PNG));

        $this->actingAs($user)
            ->post(route('quotes.store'), $payload)
            ->assertSessionHasNoErrors();

        $quote = Quote::latest('id')->firstOrFail();
        $quoteProduct = $quote->quoteProducts()->firstOrFail();

        $this->assertTrue($quoteProduct->has_low_price);
        $this->assertTrue($quoteProduct->hasMedia('low_price_evidence'));
    }

    private function makeQuoteContext(): array
    {
        $user = User::factory()->create();

        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Prospecto',
        ]);

        $brand = Brand::create(['name' => 'Marca de prueba']);

        $product = Product::create([
            'name' => 'Producto de prueba',
            'product_type' => 'Producto',
            'code' => 'QUOTE-TEST-' . uniqid(),
            'brand_id' => $brand->id,
            'measure_unit' => 'pz',
            'base_price' => 100,
            'cost' => 50,
        ]);

        return [$user, $branch, $product];
    }

    private function payload(Branch $branch, Product $product): array
    {
        return [
            'branch_id' => $branch->id,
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
                    'low_price_reason' => null,
                ],
            ],
        ];
    }
}
