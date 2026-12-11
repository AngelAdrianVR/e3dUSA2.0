<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionTask;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockShortage;
use App\Models\User;
use App\Services\SaleStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StockShortageSubstitutionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        Role::findOrCreate('Super Administrador', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = User::factory()->create();
        $this->user->assignRole('Super Administrador');

        $this->branch = Branch::create([
            'name' => 'Cliente de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);
    }

    public function test_substituting_a_shortage_deducts_the_substitute_stock_and_clears_the_debt(): void
    {
        $original = $this->makeProduct('Medallón brandeado', 'MED-B', 0, false);
        $substitute = $this->makeProduct('Medallón liso', 'MED-L', 10, true);

        [$sale, $shortage] = $this->makeSaleWithShortage($original, 5);

        $this->actingAs($this->user)
            ->post(route('products.stock-shortage.substitute', [$original->id, $shortage->id]), [
                'substitute_product_id' => $substitute->id,
            ])
            ->assertOk();

        $shortage->refresh();

        $this->assertEquals(0, (float) $shortage->quantity_pending);
        $this->assertEquals(5, (float) $shortage->substituted_quantity);
        $this->assertSame($substitute->id, $shortage->substitute_product_id);
        $this->assertNotNull($shortage->substituted_at);
        $this->assertNotNull($shortage->resolved_at);

        $this->assertEquals(5, (float) $substitute->storages()->first()->fresh()->quantity);
        $this->assertEquals(0, (float) $original->storages()->first()->fresh()->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $substitute->id,
            'type' => 'Salida',
            'quantity_change' => 5,
        ]);

        $movement = StockMovement::where('product_id', $substitute->id)->latest('id')->first();
        $this->assertStringContainsString($shortage->folio, $movement->notes);
        $this->assertStringContainsString('Medallón brandeado', $movement->notes);
    }

    public function test_substitution_requires_enough_stock_of_the_substitute_product(): void
    {
        $original = $this->makeProduct('Medallón brandeado', 'MED-B', 0, false);
        $substitute = $this->makeProduct('Medallón liso', 'MED-L', 2, true);

        [, $shortage] = $this->makeSaleWithShortage($original, 5);

        $this->actingAs($this->user)
            ->post(route('products.stock-shortage.substitute', [$original->id, $shortage->id]), [
                'substitute_product_id' => $substitute->id,
            ])
            ->assertStatus(422);

        $this->assertEquals(5, (float) $shortage->fresh()->quantity_pending);
        $this->assertEquals(2, (float) $substitute->storages()->first()->fresh()->quantity);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $substitute->id]);
    }

    public function test_reverting_the_sale_returns_the_substituted_pieces_to_the_substitute_stock(): void
    {
        $original = $this->makeProduct('Medallón brandeado', 'MED-B', 0, false);
        $substitute = $this->makeProduct('Medallón liso', 'MED-L', 10, true);

        [$sale, $shortage] = $this->makeSaleWithShortage($original, 5);

        app(SaleStockService::class)->substitute($shortage, $substitute, $this->user->id);

        $this->assertEquals(5, (float) $substitute->storages()->first()->fresh()->quantity);

        app(SaleStockService::class)->revert($sale->fresh());

        // Al revertir la orden el sustituto recupera sus piezas y el original no se altera.
        $this->assertEquals(10, (float) $substitute->storages()->first()->fresh()->quantity);
        $this->assertEquals(0, (float) $original->storages()->first()->fresh()->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $substitute->id,
            'type' => 'Entrada',
            'quantity_change' => 5,
        ]);
    }

    public function test_the_last_production_task_cannot_finish_with_an_unresolved_shortage(): void
    {
        $original = $this->makeProduct('Medallón brandeado', 'MED-B', 0, false);
        $substitute = $this->makeProduct('Medallón liso', 'MED-L', 10, true);

        [$sale, $shortage, $saleProduct] = $this->makeSaleWithShortage($original, 5);

        $production = Production::create([
            'sale_product_id' => $saleProduct->id,
            'quantity_to_produce' => 5,
            'status' => 'Pendiente',
            'created_by_user_id' => $this->user->id,
        ]);

        $task = ProductionTask::create([
            'production_id' => $production->id,
            'operator_id' => $this->user->id,
            'name' => 'Tarea final',
            'estimated_time_minutes' => 10,
            'status' => 'En Proceso',
            'started_at' => now()->subHour(),
        ]);

        $payload = ['status' => 'Terminada', 'scrap' => 0, 'scrap_items' => []];

        $this->actingAs($this->user)
            ->put(route('production-tasks.updateStatus', $task), $payload)
            ->assertSessionHasErrors('error');

        $this->assertSame('En Proceso', $task->fresh()->status);

        $this->actingAs($this->user)
            ->post(route('products.stock-shortage.substitute', [$original->id, $shortage->id]), [
                'substitute_product_id' => $substitute->id,
            ])
            ->assertOk();

        $this->actingAs($this->user)
            ->put(route('production-tasks.updateStatus', $task), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame('Terminada', $task->fresh()->status);
    }

    /**
     * @return array{0: Sale, 1: StockShortage, 2: \App\Models\SaleProduct}
     */
    private function makeSaleWithShortage(Product $product, int $quantity): array
    {
        $sale = Sale::create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => $quantity * 10,
        ]);

        $saleProduct = $sale->saleProducts()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => 10,
            'quantity_to_produce' => $quantity,
            'quantity_produced' => 0,
            'quantity_shipped' => 0,
        ]);

        app(SaleStockService::class)->apply($sale->fresh());

        $shortage = StockShortage::where('sale_id', $sale->id)
            ->where('product_id', $product->id)
            ->pending()
            ->firstOrFail();

        return [$sale->fresh(), $shortage, $saleProduct->fresh()];
    }

    private function makeProduct(string $name, string $code, float $stock, bool $isComponent): Product
    {
        $brand = Brand::firstOrCreate(['name' => 'MARCA DE PRUEBA']);

        $product = Product::create([
            'name' => $name,
            'code' => $code,
            'product_type' => 'Producto',
            'brand_id' => $brand->id,
            'cost' => 10,
            'base_price' => 50,
            'currency' => 'MXN',
            'is_sellable' => true,
            'is_purchasable' => true,
            'is_used_as_component' => $isComponent,
            'measure_unit' => 'Pieza(s)',
            'min_quantity' => 1,
        ]);

        $product->storages()->create(['quantity' => $stock]);

        return $product;
    }
}
