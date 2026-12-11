<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_current_stock_records_the_inventory_movement(): void
    {
        $user = User::factory()->create();
        $family = ProductFamily::create(['name' => 'Familia de prueba', 'key' => 'FAM']);
        $brand = Brand::create(['name' => 'Marca de prueba']);

        $product = Product::create([
            'name' => 'Producto de prueba',
            'product_type' => 'Producto',
            'code' => 'STOCK-EDIT-TEST-' . uniqid(),
            'brand_id' => $brand->id,
            'product_family_id' => $family->id,
            'measure_unit' => 'pz',
            'base_price' => 100,
            'cost' => 50,
        ]);

        $storage = $product->storages()->create(['quantity' => 40, 'location' => 'A1']);

        $this->actingAs($user)
            ->put(route('catalog-products.update', $product), $this->payload($product, $family, $brand, 400))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'storage_id' => $storage->id,
            'type' => 'Entrada',
            'quantity_change' => 360,
            'quantity_before' => 40,
            'quantity_after' => 400,
        ]);
        $this->assertStringContainsString(
            'formulario de edición',
            (string) $storage->stockMovements()->latest('id')->value('notes')
        );
        $this->assertSame(400.0, (float) $storage->fresh()->quantity);

        // Reducir la existencia desde el mismo formulario registra la salida correspondiente.
        $this->actingAs($user)
            ->put(route('catalog-products.update', $product), $this->payload($product, $family, $brand, 100))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'storage_id' => $storage->id,
            'type' => 'Salida',
            'quantity_change' => 300,
            'quantity_before' => 400,
            'quantity_after' => 100,
        ]);
        $this->assertSame(100.0, (float) $storage->fresh()->quantity);
    }

    private function payload(Product $product, ProductFamily $family, Brand $brand, float $currentStock): array
    {
        return [
            'name' => $product->name,
            'code' => $product->code,
            'product_type_key' => 'P',
            'is_sellable' => true,
            'is_purchasable' => true,
            'is_used_as_component' => false,
            'requires_director_approval' => false,
            'cost' => 50,
            'currency' => 'MXN',
            'base_price' => 100,
            'brand_id' => $brand->id,
            'product_family_id' => $family->id,
            'material' => 'M',
            'measure_unit' => 'pz',
            'min_quantity' => 1,
            'max_quantity' => 1000,
            'current_stock' => $currentStock,
            'location' => 'A1',
            'components' => [],
            'production_processes' => [],
        ];
    }
}
