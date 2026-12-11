<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProduct;
use App\Models\StockMovement;
use App\Models\StockShortage;
use App\Models\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Concentra los movimientos de inventario de las órdenes de venta / stock.
 *
 * Además de descontar existencias, guarda en `stock_shortages` la cantidad que no
 * pudo cubrirse con stock (adeudo). Esa cantidad se ofrece rebajar cuando el
 * producto entra nuevamente al almacén.
 */
class SaleStockService
{
    /**
     * Aplica los descuentos de inventario de una orden recién creada o clonada.
     */
    public function apply(Sale $sale): void
    {
        $sale->load([
            'saleProducts.product.storages',
            'saleProducts.product.parent.storages',
            'saleProducts.product.components.storages',
            'saleProducts.product.parent.components.storages',
        ]);

        $isSale = $sale->type === 'venta';

        foreach ($sale->saleProducts as $saleProduct) {
            $product = $saleProduct->product;

            if (!$product) {
                continue;
            }

            $quantity = (float) $saleProduct->quantity;

            if (!$isSale) {
                // En órdenes de stock el producto terminado es lo que se va a producir.
                $saleProduct->update(['quantity_to_produce' => $quantity]);
                $this->applyComponents($sale, $saleProduct, $product, $quantity, $isSale);

                continue;
            }

            // Las personalizaciones (variantes) no manejan stock propio: se usa el del padre.
            $stockProduct = $this->stockProductFor($product);

            if ($product->actual_components->isEmpty()) {
                $this->applyFinishedProduct($sale, $saleProduct, $stockProduct, $quantity);
            } else {
                // Productos con componentes (llavero + medallón): se descuentan los
                // componentes, no el producto terminado.
                $saleProduct->update(['quantity_to_produce' => $quantity]);
            }

            $this->applyComponents($sale, $saleProduct, $product, $quantity, $isSale);
        }
    }

    /**
     * Revierte los descuentos de inventario de una orden antes de recalcularlos o eliminarla.
     *
     * La cantidad a devolver se calcula con las piezas que siguen pendientes: lo que se
     * descontó originalmente es (cantidad requerida - cantidad pendiente).
     */
    public function revert(Sale $sale): void
    {
        $sale->load([
            'saleProducts.product.storages',
            'saleProducts.product.parent.storages',
            'saleProducts.product.components.storages',
            'saleProducts.product.parent.components.storages',
            'saleProducts.shortages',
            'saleProducts.shortages.product',
            'saleProducts.shortages.substituteProduct.storages',
        ]);

        $isSale = $sale->type === 'venta';

        foreach ($sale->saleProducts as $saleProduct) {
            $product = $saleProduct->product;

            if (!$product) {
                continue;
            }

            $quantity = (float) $saleProduct->quantity;
            $shortages = $saleProduct->shortages;

            if ($isSale) {
                // Las personalizaciones revierten el stock de su producto padre.
                $stockProduct = $this->stockProductFor($product);

                // Adeudos de producto terminado de esta línea (los productos compuestos no los generan).
                $finishedShortages = $shortages
                    ->where('product_id', $stockProduct->id)
                    ->where('is_component', false);

                // Si existen adeudos registrados se usa lo que sigue pendiente; si no existen
                // (productos compuestos, órdenes antiguas o líneas cubiertas al 100% por stock)
                // se conserva el cálculo anterior basado en quantity_to_produce. Las piezas
                // cubiertas con un sustituto no salieron de este producto.
                $notDeducted = (float) $finishedShortages->sum('quantity_pending')
                    + (float) $finishedShortages->sum('substituted_quantity');

                $takenFromStock = $finishedShortages->isNotEmpty()
                    ? round(max($quantity - $notDeducted, 0), 2)
                    : round(max($quantity - (float) $saleProduct->quantity_to_produce, 0), 2);

                $storage = $stockProduct->storages->first();

                if ($takenFromStock > 0 && $storage) {
                    $storage->increment('quantity', $takenFromStock);

                    StockMovement::record([
                        'product_id' => $stockProduct->id,
                        'storage_id' => $storage->id,
                        'quantity_change' => $takenFromStock,
                        'type' => 'Entrada',
                        'notes' => "Reversión por Orden de venta #{$sale->id}",
                    ]);
                } elseif ($finishedShortages->isNotEmpty() && $storage) {
                    // El producto no tenía existencias: lo descontado fue un adeudo. Se
                    // registra el movimiento en ceros para dejar rastro de la reversión
                    // sin alterar el stock real.
                    $pending = round((float) $finishedShortages->sum('quantity_pending'), 2);

                    if ($pending > 0) {
                        StockMovement::record([
                            'product_id' => $stockProduct->id,
                            'storage_id' => $storage->id,
                            'quantity_change' => 0,
                            'type' => 'Entrada',
                            'notes' => "Reversión de adeudo ({$pending} pza) por Orden de venta #{$sale->id} (sin existencias en stock)",
                        ]);
                    }
                }
            }

            foreach ($product->actual_components as $component) {
                $requiredQuantity = (float) $component->pivot->quantity * $quantity;

                $componentShortages = $shortages
                    ->where('product_id', $component->id)
                    ->where('is_component', true);

                $deducted = $componentShortages->isNotEmpty()
                    ? round(max($requiredQuantity - (
                        (float) $componentShortages->sum('quantity_pending')
                        + (float) $componentShortages->sum('substituted_quantity')
                    ), 0), 2)
                    : $requiredQuantity;

                $componentStorage = $component->storages->first();

                if ($deducted > 0 && $componentStorage) {
                    $componentStorage->increment('quantity', $deducted);

                    StockMovement::record([
                        'product_id' => $component->id,
                        'storage_id' => $componentStorage->id,
                        'quantity_change' => $deducted,
                        'type' => 'Entrada',
                        'notes' => "Reversión de material para Orden #{$sale->id}",
                    ]);
                } elseif ($componentShortages->isNotEmpty() && $componentStorage) {
                    // Componente sin existencias: solo se revierte el adeudo.
                    $pending = round((float) $componentShortages->sum('quantity_pending'), 2);

                    if ($pending > 0) {
                        StockMovement::record([
                            'product_id' => $component->id,
                            'storage_id' => $componentStorage->id,
                            'quantity_change' => 0,
                            'type' => 'Entrada',
                            'notes' => "Reversión de adeudo de componente ({$pending} pza) para Orden #{$sale->id} (sin existencias en stock)",
                        ]);
                    }
                }
            }

            $this->revertSubstitutions($sale, $shortages);
        }

        StockShortage::where('sale_id', $sale->id)->delete();
    }

    /**
     * Cubre las piezas pendientes de un adeudo con otro producto componente.
     *
     * A diferencia de la rebaja normal, el stock se descuenta del producto
     * sustituto y el adeudo queda marcado como resuelto por sustitución.
     *
     * @return array{quantity: float, folio: string, remaining: float}
     */
    public function substitute(StockShortage $shortage, Product $substitute, ?int $userId = null): array
    {
        $shortage->loadMissing(['product', 'sale', 'saleProduct.product']);

        $quantity = round((float) $shortage->quantity_pending, 2);

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'substitute_product_id' => 'El adeudo ya no tiene piezas pendientes.',
            ]);
        }

        $stockProduct = $this->stockProductFor($substitute);
        $storage = $stockProduct->storages()->lockForUpdate()->first();
        $available = $storage ? (float) $storage->quantity : 0;

        if (!$storage || $available < $quantity) {
            throw ValidationException::withMessages([
                'substitute_product_id' => "No hay existencias suficientes de {$stockProduct->name}. Disponible: {$available} {$stockProduct->measure_unit}.",
            ]);
        }

        $folio = $shortage->folio;
        $originalName = $shortage->product?->name;

        $storage->decrement('quantity', $quantity);

        StockMovement::record([
            'product_id' => $stockProduct->id,
            'storage_id' => $storage->id,
            'quantity_change' => $quantity,
            'type' => 'Salida',
            'notes' => "Rebaja para {$folio} por sustitución del producto {$originalName} ({$quantity} pza)",
        ]);

        $shortage->update([
            'substitute_product_id' => $substitute->id,
            'substituted_quantity' => $quantity,
            'quantity_pending' => 0,
            'substituted_at' => now(),
            'substituted_by' => $userId,
            'resolved_at' => now(),
            'resolved_by' => $userId,
        ]);

        return [
            'quantity' => $quantity,
            'folio' => $folio,
            'remaining' => 0.0,
        ];
    }

    /**
     * Devuelve al inventario del sustituto las piezas que cubrieron un adeudo
     * cuando la orden se revierte (edición o eliminación).
     */
    private function revertSubstitutions(Sale $sale, $shortages): void
    {
        foreach ($shortages as $shortage) {
            $quantity = round((float) $shortage->substituted_quantity, 2);

            if ($quantity <= 0 || !$shortage->substituteProduct) {
                continue;
            }

            $stockProduct = $this->stockProductFor($shortage->substituteProduct);
            $storage = $stockProduct->storages->first();

            if (!$storage) {
                continue;
            }

            $storage->increment('quantity', $quantity);

            StockMovement::record([
                'product_id' => $stockProduct->id,
                'storage_id' => $storage->id,
                'quantity_change' => $quantity,
                'type' => 'Entrada',
                'notes' => "Reversión por sustitución de {$shortage->product?->name} por {$stockProduct->name} (Orden #{$sale->id})",
            ]);
        }
    }

    /**
     * Producto que resguarda el stock de una línea de la orden.
     *
     * Las personalizaciones (productos con `parent_id`) no manejan inventario
     * propio: su existencia vive en el producto padre (p. ej. el llavero virgen).
     */
    private function stockProductFor(Product $product): Product
    {
        if ($product->parent_id) {
            $product->loadMissing('parent');

            if ($product->parent) {
                return $product->parent;
            }
        }

        return $product;
    }

    private function applyFinishedProduct(Sale $sale, SaleProduct $saleProduct, Product $product, float $quantity): void
    {
        $storage = $product->storages->first();
        $available = $storage ? max((float) $storage->quantity, 0) : 0;

        $takenFromStock = min($quantity, $available);
        $shortage = round($quantity - $takenFromStock, 2);

        $saleProduct->update(['quantity_to_produce' => $shortage]);

        if ($takenFromStock > 0 && $storage) {
            $storage->decrement('quantity', $takenFromStock);

            StockMovement::record([
                'product_id' => $product->id,
                'storage_id' => $storage->id,
                'quantity_change' => $takenFromStock,
                'type' => 'Salida',
                'notes' => "Descuento por Orden de venta #{$sale->id}",
            ]);
        }

        if ($shortage > 0 && $product->actual_components->isEmpty()) {
            // Los productos compuestos no generan adeudo de producto terminado:
            // su faltante se controla por los componentes que se rebajan.
            $this->recordShortage($sale, $saleProduct, $product, $storage, $shortage, false);
        }
    }

    private function applyComponents(Sale $sale, SaleProduct $saleProduct, Product $product, float $quantity, bool $isSale): void
    {
        foreach ($product->actual_components as $component) {
            $requiredQuantity = (float) $component->pivot->quantity * $quantity;

            if ($requiredQuantity <= 0) {
                continue;
            }

            $componentStorage = $component->storages->first();
            $available = $componentStorage ? max((float) $componentStorage->quantity, 0) : 0;

            $discountQuantity = min($requiredQuantity, $available);
            $shortage = round($requiredQuantity - $discountQuantity, 2);

            if ($discountQuantity > 0 && $componentStorage) {
                $componentStorage->decrement('quantity', $discountQuantity);

                $notes = $isSale
                    ? "Descuento de componentes para {$quantity} de {$product->name} (Orden #{$sale->id})"
                    : "Descuento de componentes para {$quantity} de {$product->name} para stock.";

                StockMovement::record([
                    'product_id' => $component->id,
                    'storage_id' => $componentStorage->id,
                    'quantity_change' => $discountQuantity,
                    'type' => 'Salida',
                    'notes' => $notes,
                ]);
            }

            if ($isSale && $shortage > 0) {
                $this->recordShortage($sale, $saleProduct, $component, $componentStorage, $shortage, true);
            }
        }
    }

    private function recordShortage(
        Sale $sale,
        SaleProduct $saleProduct,
        Product $product,
        ?Storage $storage,
        float $quantity,
        bool $isComponent
    ): void {
        StockShortage::create([
            'sale_id' => $sale->id,
            'sale_product_id' => $saleProduct->id,
            'product_id' => $product->id,
            'storage_id' => $storage?->id,
            'quantity' => $quantity,
            'quantity_pending' => $quantity,
            'is_component' => $isComponent,
            'notes' => $isComponent
                ? "Faltante de {$product->name} (componente) para {$saleProduct->quantity} de {$saleProduct->product?->name}"
                : "Faltante de {$product->name} para la orden",
        ]);
    }
}
