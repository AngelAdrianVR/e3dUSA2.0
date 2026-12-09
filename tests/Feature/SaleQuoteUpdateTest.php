<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockShortage;
use App\Models\User;
use App\Services\SaleQuoteUpdateService;
use App\Services\SaleStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SaleQuoteUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->user = User::factory()->create();

        $this->branch = Branch::create([
            'name' => 'Cliente de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);
    }

    public function test_it_detects_when_the_quote_has_a_newer_version_and_lists_unlinked_products(): void
    {
        [$sale, $quoteV2, $newProduct] = $this->makeSaleWithUpdatedQuote();

        $status = app(SaleQuoteUpdateService::class)->status($sale);

        $this->assertNotNull($status);
        $this->assertSame(1, $status['current_version']);
        $this->assertSame(2, $status['latest_version']);
        $this->assertSame($quoteV2->id, $status['quote_id']);
        $this->assertSame(['Producto nuevo'], array_column($status['new_products'], 'name'));
        $this->assertSame($newProduct->id, $status['new_products'][0]['product_id']);
    }

    public function test_it_does_not_report_anything_when_the_sale_is_up_to_date(): void
    {
        [$sale, $quoteV2] = $this->makeSaleWithUpdatedQuote();

        $sale->update(['quote_id' => $quoteV2->id]);

        $this->assertNull(app(SaleQuoteUpdateService::class)->status($sale->fresh()));
    }

    public function test_it_syncs_products_amounts_tooling_freight_and_notes(): void
    {
        [$sale, $quoteV2, $newProduct] = $this->makeSaleWithUpdatedQuote();
        $originalProductId = $sale->saleProducts()->value('product_id');

        $this->assertNull($sale->authorized_at);
        $this->assertTrue((bool) $sale->authorization_withdrawn_for_edit);

        $summary = app(SaleQuoteUpdateService::class)->sync($sale, $this->user, true, []);

        $sale->refresh();

        $this->assertSame($quoteV2->id, $sale->quote_id);
        $this->assertSame('250.00', $sale->tooling_cost);
        $this->assertSame('Flete pagado', $sale->freight_option);
        $this->assertEquals(80, (float) $sale->freight_cost);
        $this->assertSame('Notas nuevas de la cotización', $sale->notes);
        // La reautorización la realiza el controlador (mismo flujo que la edición).
        $this->assertSame('Jefe Original', $sale->authorized_user_name);

        $existing = $sale->saleProducts()->where('product_id', $originalProductId)->first();
        $this->assertEquals(3, (float) $existing->quantity);
        $this->assertEquals(120, (float) $existing->price);

        $added = $sale->saleProducts()->where('product_id', $newProduct->id)->first();
        $this->assertNotNull($added);
        $this->assertEquals(2, (float) $added->quantity);
        $this->assertEquals(50, (float) $added->price);

        $this->assertDatabaseHas('branch_product', [
            'branch_id' => $this->branch->id,
            'product_id' => $newProduct->id,
        ]);

        $this->assertDatabaseHas('branch_price_history', [
            'branch_id' => $this->branch->id,
            'product_id' => $newProduct->id,
            'price' => 50,
            'valid_to' => null,
        ]);

        $this->assertSame(1, $summary['linked_products']);
        $this->assertEquals(460, (float) $sale->total_amount);
    }

    public function test_it_requires_linking_new_products_before_updating(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote();

        $this->expectException(ValidationException::class);

        app(SaleQuoteUpdateService::class)->sync($sale, $this->user, false, []);
    }

    public function test_it_creates_and_links_custom_products_from_the_quote(): void
    {
        $sale = $this->makeSaleWithUpdatedQuote(withCustomLine: true)[0];
        $service = app(SaleQuoteUpdateService::class);

        $status = $service->status($sale);
        $custom = collect($status['new_products'])->firstWhere('is_custom', true);

        $this->assertNotNull($custom);
        $this->assertTrue(collect($status['brands'])->isNotEmpty());

        $brand = Brand::first();

        $service->sync($sale, $this->user, true, [$custom['quote_product_id'] => $brand->id]);

        $product = Product::where('name', 'Troquel especial')->first();

        $this->assertNotNull($product);
        $this->assertSame($brand->id, (int) $product->brand_id);
        $this->assertDatabaseHas('branch_product', [
            'branch_id' => $this->branch->id,
            'product_id' => $product->id,
        ]);

        $this->assertNotNull($sale->fresh()->saleProducts()->where('product_id', $product->id)->first());
    }

    public function test_the_sale_show_page_exposes_the_quote_update_notice(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote();

        $this->actingAs($this->user)
            ->get(route('sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Sale/Show')
                ->where('quoteUpdate.current_version', 1)
                ->where('quoteUpdate.latest_version', 2)
                ->has('quoteUpdate.new_products', 1));
    }

    public function test_the_sync_endpoint_updates_the_order_from_the_latest_quote(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote();

        $this->actingAs($this->user)
            ->post(route('sales.sync-quote', $sale), [
                'link_new_products' => true,
                'custom_brands' => [],
            ])
            ->assertRedirect();

        $sale->refresh();

        $this->assertSame(2, (int) $sale->quote->version);
        $this->assertSame('Notas nuevas de la cotización', $sale->notes);
        $this->assertCount(2, $sale->saleProducts);
    }

    public function test_the_sync_is_blocked_while_the_order_is_authorized(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote();

        $sale->update([
            'authorized_at' => now(),
            'status' => 'Autorizada',
            'authorization_withdrawn_for_edit' => false,
        ]);

        $this->actingAs($this->user)
            ->post(route('sales.sync-quote', $sale), ['link_new_products' => true])
            ->assertSessionHasErrors(['quote']);

        // No se aplicó nada.
        $this->assertSame(1, (int) $sale->fresh()->quote->version);
        $this->assertCount(1, $sale->fresh()->saleProducts);
    }

    public function test_the_sync_endpoint_reauthorizes_the_order_after_updating(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote();

        $this->actingAs($this->user)
            ->post(route('sales.sync-quote', $sale), [
                'link_new_products' => true,
                'custom_brands' => [],
            ])
            ->assertRedirect();

        $sale->refresh();

        $this->assertNotNull($sale->authorized_at);
        $this->assertSame('Autorizada', $sale->status);
        $this->assertSame('Jefe Original', $sale->authorized_user_name);
        $this->assertFalse((bool) $sale->authorization_withdrawn_for_edit);
    }

    public function test_the_order_ends_with_exactly_the_products_of_the_quote(): void
    {
        [$sale, $quoteV2] = $this->makeSaleWithUpdatedQuote(replaceProducts: true);

        $quoteProductIds = $quoteV2->quoteProducts()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $summary = app(SaleQuoteUpdateService::class)->sync($sale, $this->user, true, []);

        $sale->refresh();

        $saleProductIds = $sale->saleProducts()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame($quoteProductIds, $saleProductIds);
        $this->assertSame(1, $summary['removed_products']);
        $this->assertEquals(100, (float) $sale->total_amount);
    }

    public function test_it_does_not_remove_lines_with_production_started(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote(replaceProducts: true);

        $sale->saleProducts()->first()->production()->create([
            'created_by_user_id' => $this->user->id,
            'quantity_to_produce' => 1,
            'status' => 'En Proceso',
            'started_at' => now(),
        ]);

        $this->expectException(ValidationException::class);

        app(SaleQuoteUpdateService::class)->sync($sale, $this->user, true, []);
    }

    public function test_removing_a_product_restores_its_stock_and_clears_shortages(): void
    {
        [$sale, , $newProduct] = $this->makeSaleWithUpdatedQuote(replaceProducts: true);

        $line = $sale->saleProducts()->first();
        $product = Product::find($line->product_id);
        $product->storages()->first()->update(['quantity' => 100]);
        $line->update(['quantity' => 150, 'quantity_to_produce' => 50]);

        // Simula el descuento que hizo la OV original: 100 de stock y 50 de adeudo.
        app(SaleStockService::class)->apply($sale);

        $this->assertEquals(0, (float) $product->storages()->first()->fresh()->quantity);
        $this->assertEquals(50, (float) StockShortage::where('sale_id', $sale->id)->sum('quantity_pending'));

        $summary = app(SaleQuoteUpdateService::class)->sync($sale, $this->user, true, []);

        $this->assertFalse($sale->fresh()->saleProducts()->where('product_id', $product->id)->exists());
        $this->assertEquals(100, (float) $product->storages()->first()->fresh()->quantity);
        $this->assertEquals(0, (float) StockShortage::where('sale_id', $sale->id)->where('product_id', $product->id)->sum('quantity_pending'));
        $this->assertSame(1, $summary['removed_products']);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'Entrada',
            'quantity_change' => 100,
        ]);

        // El producto nuevo de la cotización sí descuenta/shortage (no tenía stock).
        $this->assertEquals(2, (float) StockShortage::where('sale_id', $sale->id)->where('product_id', $newProduct->id)->sum('quantity_pending'));
    }

    public function test_reverting_a_product_without_stock_records_the_shortage_reversal(): void
    {
        [$sale] = $this->makeSaleWithUpdatedQuote(replaceProducts: true);

        $line = $sale->saleProducts()->first();
        $product = Product::find($line->product_id);

        app(SaleStockService::class)->apply($sale);

        $this->assertEquals(1, (float) StockShortage::where('sale_id', $sale->id)->where('product_id', $product->id)->sum('quantity_pending'));
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $product->id]);

        app(SaleQuoteUpdateService::class)->sync($sale, $this->user, true, []);

        $this->assertFalse($sale->fresh()->saleProducts()->where('product_id', $product->id)->exists());
        $this->assertEquals(0, (float) StockShortage::where('sale_id', $sale->id)->where('product_id', $product->id)->sum('quantity_pending'));
        // Sin existencias no cambia el stock, pero sí queda el rastro de la reversión del adeudo.
        $this->assertEquals(0, (float) $product->storages()->first()->fresh()->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'Entrada',
            'quantity_change' => 0,
        ]);
    }

    public function test_personalizations_move_the_stock_of_the_parent_product(): void
    {
        $parent = $this->makeProduct('Llavero virgen', 'GEN-001', 100);
        $parent->storages()->first()->update(['quantity' => 100]);

        $variant = $this->makeProduct('Llavero grabado', 'GEN-001-P1', 100);
        $variant->update(['parent_id' => $parent->id]);

        $sale = $this->makePlainSale($variant, 10);

        app(SaleStockService::class)->apply($sale);

        $this->assertEquals(90, (float) $parent->storages()->first()->fresh()->quantity);
        $this->assertEquals(0, (float) $variant->storages()->first()->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $parent->id,
            'type' => 'Salida',
            'quantity_change' => 10,
        ]);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $variant->id]);
    }

    public function test_products_with_components_deduct_only_components(): void
    {
        $finished = $this->makeProduct('Llavero con medallon', 'LM-001', 100);
        $finished->storages()->first()->update(['quantity' => 50]);

        $base = $this->makeProduct('Llavero base', 'LB-001', 10);
        $base->storages()->first()->update(['quantity' => 100]);

        $medal = $this->makeProduct('Medallon', 'MED-001', 5);
        $medal->storages()->first()->update(['quantity' => 40]);

        $finished->components()->attach($base->id, ['quantity' => 1, 'cost' => 0]);
        $finished->components()->attach($medal->id, ['quantity' => 1, 'cost' => 0]);

        $sale = $this->makePlainSale($finished, 10);
        $stock = app(SaleStockService::class);

        $stock->apply($sale);

        // El producto terminado no se toca: solo los componentes.
        $this->assertEquals(50, (float) $finished->storages()->first()->fresh()->quantity);
        $this->assertEquals(90, (float) $base->storages()->first()->fresh()->quantity);
        $this->assertEquals(30, (float) $medal->storages()->first()->fresh()->quantity);
        $this->assertEquals(10, (int) $sale->saleProducts()->value('quantity_to_produce'));
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $finished->id]);

        $stock->revert($sale);

        $this->assertEquals(100, (float) $base->storages()->first()->fresh()->quantity);
        $this->assertEquals(40, (float) $medal->storages()->first()->fresh()->quantity);
        $this->assertEquals(50, (float) $finished->storages()->first()->fresh()->quantity);
    }

    private function makePlainSale(Product $product, int $quantity): Sale
    {
        $sale = Sale::create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => $quantity * 10,
            'authorized_user_name' => 'Jefe Original',
            'authorized_at' => now()->subDay(),
        ]);

        $sale->saleProducts()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => 10,
            'quantity_to_produce' => $quantity,
            'quantity_produced' => 0,
            'quantity_shipped' => 0,
        ]);

        return $sale->fresh();
    }

    /**
     * Crea una OV vinculada a la versión 1 y una versión 2 con cambios.
     *
     * @return array{0: Sale, 1: Quote, 2: Product}
     */
    private function makeSaleWithUpdatedQuote(bool $withCustomLine = false, bool $replaceProducts = false): array
    {
        $existingProduct = $this->makeProduct('Producto original', 'ORI-001', 100);
        $newProduct = $this->makeProduct('Producto nuevo', 'NUE-001', 50);

        $this->branch->products()->attach($existingProduct->id);

        $quoteV1 = $this->makeQuote([
            'tooling_cost' => '0.00',
            'notes' => 'Notas viejas',
            'version' => 1,
        ]);
        $quoteV1->update(['root_quote_id' => $quoteV1->id]);

        $quoteV1->quoteProducts()->create([
            'product_id' => $existingProduct->id,
            'quantity' => 1,
            'unit_price' => 100,
            'customer_approval_status' => 'Aprobado',
        ]);

        $sale = Sale::create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'quote_id' => $quoteV1->id,
            'status' => 'Pendiente',
            'type' => 'venta',
            'tooling_cost' => '0.00',
            'freight_option' => 'Por cuenta del cliente',
            'freight_cost' => 0,
            'notes' => 'Notas viejas',
            'total_amount' => 100,
            // Orden previamente autorizada con la autorización retirada para editarla.
            'authorized_user_name' => 'Jefe Original',
            'authorized_at' => null,
            'authorization_withdrawn_for_edit' => true,
        ]);

        $sale->saleProducts()->create([
            'product_id' => $existingProduct->id,
            'quantity' => 1,
            'price' => 100,
            'quantity_to_produce' => 1,
            'quantity_produced' => 0,
            'quantity_shipped' => 0,
        ]);

        $quoteV1->update(['sale_id' => $sale->id]);

        Quote::where('root_quote_id', $quoteV1->id)->update(['is_active' => false]);

        $quoteV2 = $this->makeQuote([
            'tooling_cost' => '250.00',
            'freight_option' => 'Flete pagado',
            'freight_cost' => 80,
            'notes' => 'Notas nuevas de la cotización',
            'version' => 2,
            'root_quote_id' => $quoteV1->id,
            'is_active' => true,
        ]);

        $quoteV2->quoteProducts()->create([
            'product_id' => $existingProduct->id,
            'quantity' => 3,
            'unit_price' => 120,
            'customer_approval_status' => 'Aprobado',
        ]);

        if ($replaceProducts) {
            // La nueva versión reemplaza los productos: se quita el original.
            $quoteV2->quoteProducts()->where('product_id', $existingProduct->id)->delete();
        }

        $quoteV2->quoteProducts()->create([
            'product_id' => $newProduct->id,
            'quantity' => 2,
            'unit_price' => 50,
            'customer_approval_status' => 'Aprobado',
        ]);

        if ($withCustomLine) {
            $quoteV2->quoteProducts()->create([
                'product_id' => null,
                'custom_name' => 'Troquel especial',
                'custom_cost' => 30,
                'custom_measure_unit' => 'Pieza(s)',
                'quantity' => 1,
                'unit_price' => 75,
                'customer_approval_status' => 'Aprobado',
            ]);
        }

        return [$sale->fresh(), $quoteV2, $newProduct];
    }

    private function makeProduct(string $name, string $code, float $price): Product
    {
        $brand = Brand::firstOrCreate(['name' => 'MARCA DE PRUEBA']);

        $product = Product::create([
            'name' => $name,
            'code' => $code,
            'product_type' => 'Producto',
            'brand_id' => $brand->id,
            'cost' => 10,
            'base_price' => $price,
            'currency' => 'MXN',
            'is_sellable' => true,
            'is_purchasable' => true,
            'is_used_as_component' => false,
            'measure_unit' => 'Pieza(s)',
            'min_quantity' => 1,
        ]);

        $product->storages()->create(['quantity' => 0]);

        return $product;
    }

    private function makeQuote(array $attributes = []): Quote
    {
        return Quote::create(array_merge([
            'status' => 'Esperando respuesta',
            'receiver' => 'Receptor',
            'department' => 'Compras',
            'currency' => 'MXN',
            'tooling_cost' => '0.00',
            'freight_option' => 'Por cuenta del cliente',
            'freight_cost' => 0,
            'first_production_days' => '15',
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'version' => 1,
            'is_active' => true,
        ], $attributes));
    }
}
