<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Branch;
use App\Models\BranchPriceHistory;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SaleProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mantiene sincronizada una Orden de Venta con la última versión de su cotización.
 *
 * Cada edición de una cotización crea una nueva versión (root_quote_id + version),
 * por lo que la OV se queda apuntando a la versión con la que se creó. Este servicio
 * detecta esa diferencia y aplica a la orden solo lo que la cotización controla:
 * productos y cantidades, costo de herramental, flete y notas. Los productos de la
 * OV quedan iguales a los de la cotización; el resto de la orden (estatus,
 * autorización, envíos, facturación, etc.) no se toca.
 */
class SaleQuoteUpdateService
{
    public function __construct(
        private BranchGroupService $branchGroups,
        private SaleStockService $saleStock
    ) {
    }

    /**
     * Datos para el aviso en el detalle de la venta. Devuelve null cuando la OV
     * ya está al día (o no proviene de una cotización).
     */
    public function status(Sale $sale): ?array
    {
        $latest = $this->latestQuoteFor($sale);

        if (!$latest) {
            return null;
        }

        $current = $sale->quote;
        $newProducts = $this->newProductsFor($sale, $latest);
        $hasCustomProducts = collect($newProducts)->contains(fn ($item) => $item['is_custom']);

        return [
            'current_version' => (int) $current->version,
            'latest_version' => (int) $latest->version,
            'quote_id' => $latest->id,
            'edited_at' => optional($latest->created_at)->toIso8601String(),
            'new_products' => $newProducts,
            // Productos de la OV que ya no están en la cotización (se retirarán al aplicar).
            'removed_products' => $this->removedProductsFor($sale, $latest),
            // Solo se envían las marcas cuando hay productos por registrar en el catálogo.
            'brands' => $hasCustomProducts
                ? Brand::orderBy('name')->get(['id', 'name'])
                : [],
        ];
    }

    /**
     * Aplica a la OV los datos de la última versión de su cotización.
     *
     * @param  array<int, int|null>  $customBrands  Marca elegida por cada línea custom (quote_product_id => brand_id).
     * @return array{updated_products: int, added_products: int, removed_products: int, linked_products: int}
     */
    public function sync(Sale $sale, ?User $user, bool $linkNewProducts, array $customBrands = []): array
    {
        // Igual que la edición: una orden autorizada está bloqueada. Hay que retirar
        // la autorización ("candado") antes de sincronizarla con la cotización.
        if ($sale->authorized_at !== null) {
            throw ValidationException::withMessages([
                'quote' => 'La orden está autorizada. Retira la autorización (candado) antes de actualizarla desde la cotización.',
            ]);
        }

        $latest = $this->latestQuoteFor($sale);

        if (!$latest) {
            throw ValidationException::withMessages([
                'quote' => 'La cotización no tiene una versión más reciente que la de esta orden.',
            ]);
        }

        $newProducts = $this->newProductsFor($sale, $latest);

        if (!empty($newProducts) && !$linkNewProducts) {
            throw ValidationException::withMessages([
                'link_new_products' => 'La cotización incluye productos nuevos que aún no están vinculados al cliente.',
            ]);
        }

        return DB::transaction(function () use ($sale, $latest, $user, $linkNewProducts, $customBrands) {
            $linked = $linkNewProducts
                ? $this->linkNewProductsToClient($sale, $latest, $customBrands, $user)
                : 0;

            $lines = $latest->quoteProducts()
                ->where('customer_approval_status', 'Aprobado')
                ->with('product')
                ->get();

            $quoteProductIds = $lines->pluck('product_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (empty($quoteProductIds)) {
                throw ValidationException::withMessages([
                    'quote' => 'La cotización no tiene productos aprobados para aplicar a la orden.',
                ]);
            }

            $this->saleStock->revert($sale);

            $sale->update([
                'tooling_cost' => $latest->tooling_cost,
                'freight_option' => $latest->freight_option,
                'freight_cost' => $latest->freight_cost ?? 0,
                'notes' => $latest->notes,
            ]);

            // La OV queda con los mismos productos que la cotización: se retiran los
            // que ya no están y se colapsan líneas duplicadas del mismo producto.
            $removedProductIds = [];

            $currentLines = $sale->saleProducts()
                ->with('product:id,name', 'production')
                ->get()
                ->groupBy('product_id');

            foreach ($currentLines as $productId => $rows) {
                $rows = $rows->values();

                if (!in_array((int) $productId, $quoteProductIds, true)) {
                    foreach ($rows as $line) {
                        $this->assertLineCanBeRemoved($line);
                        $line->delete();
                        $removedProductIds[(int) $productId] = true;
                    }

                    continue;
                }

                foreach ($rows->slice(1) as $duplicate) {
                    $this->assertLineCanBeRemoved($duplicate);
                    $duplicate->delete();
                    $removedProductIds[(int) $productId] = true;
                }
            }

            $updated = 0;
            $added = 0;
            $existing = $sale->saleProducts()->get()->keyBy('product_id');

            foreach ($lines as $line) {
                if (!$line->product_id) {
                    continue;
                }

                $quantity = max(1, (int) round((float) $line->quantity));

                $payload = [
                    'quantity' => $quantity,
                    'price' => (float) $line->unit_price,
                    'has_low_price' => (bool) $line->has_low_price,
                    'low_price_reason' => $line->low_price_reason,
                    'notes' => $line->notes ?: null,
                    'customization_details' => $line->customization_details ?: null,
                ];

                $saleProduct = $existing->get($line->product_id);

                if ($saleProduct) {
                    // Las notas y la personalización capturadas en la OV se conservan
                    // si la cotización ya no trae un valor para ellas.
                    if (!$payload['notes']) {
                        unset($payload['notes']);
                    }
                    if (!$payload['customization_details']) {
                        unset($payload['customization_details']);
                    }

                    $saleProduct->update($payload);
                    $updated++;
                    continue;
                }

                $sale->saleProducts()->create($payload + [
                    'product_id' => $line->product_id,
                    'quantity_produced' => 0,
                    'quantity_shipped' => 0,
                    'quantity_to_produce' => $quantity,
                ]);
                $added++;
            }

            $sale->refresh();
            $sale->update([
                'quote_id' => $latest->id,
                'total_amount' => (float) ($sale->saleProducts()->selectRaw('COALESCE(SUM(quantity * price), 0) as total')->value('total') ?? 0),
            ]);

            // La nueva versión queda como la cotización convertida en esta OV.
            $latest->update([
                'sale_id' => $sale->id,
                'status' => 'Aceptada',
            ]);

            // El stock se recalcula con las cantidades nuevas (como en la edición de la OV).
            $this->saleStock->apply($sale);

            return [
                'updated_products' => $updated,
                'added_products' => $added,
                'removed_products' => count($removedProductIds),
                'linked_products' => $linked,
            ];
        });
    }

    /**
     * Última versión de la familia de la cotización vinculada a la OV, o null si
     * la orden ya está en la versión más reciente.
     */
    private function latestQuoteFor(Sale $sale): ?Quote
    {
        if ($sale->type !== 'venta' || !$sale->quote_id) {
            return null;
        }

        $current = $sale->quote;

        if (!$current) {
            return null;
        }

        $rootId = $current->root_quote_id ?: $current->id;

        $latest = Quote::where('root_quote_id', $rootId)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();

        if (!$latest || (int) $latest->version <= (int) $current->version) {
            return null;
        }

        return $latest;
    }

    /**
     * Productos de la nueva versión que aún no están vinculados al cliente.
     *
     * @return array<int, array<string, mixed>>
     */
    private function newProductsFor(Sale $sale, Quote $latest): array
    {
        if (!$sale->branch) {
            return [];
        }

        $linkedProductIds = $this->linkedProductIds($sale->branch);

        return $latest->quoteProducts()
            ->where('customer_approval_status', 'Aprobado')
            ->with('product')
            ->get()
            ->reject(fn ($line) => $line->product_id && $linkedProductIds->contains($line->product_id))
            ->map(fn ($line) => [
                'quote_product_id' => $line->id,
                'product_id' => $line->product_id,
                'is_custom' => is_null($line->product_id),
                'name' => $line->product_id
                    ? (optional($line->product)->name ?? 'Producto')
                    : ($line->custom_name ?: 'Producto sin nombre'),
                'code' => $line->product_id ? optional($line->product)->code : null,
                'quantity' => (float) $line->quantity,
                'unit_price' => (float) $line->unit_price,
            ])
            ->values()
            ->all();
    }

    /**
     * Productos de la OV que ya no existen en la última versión de la cotización.
     *
     * @return array<int, array<string, mixed>>
     */
    private function removedProductsFor(Sale $sale, Quote $latest): array
    {
        $quoteProductIds = $latest->quoteProducts()
            ->where('customer_approval_status', 'Aprobado')
            ->whereNotNull('product_id')
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        return $sale->saleProducts()
            ->with('product:id,name,code')
            ->get()
            ->reject(fn ($line) => in_array((int) $line->product_id, $quoteProductIds, true))
            ->unique('product_id')
            ->map(fn ($line) => [
                'name' => optional($line->product)->name ?? 'Producto',
                'code' => optional($line->product)->code,
                'quantity' => (float) $line->quantity,
            ])
            ->values()
            ->all();
    }

    /**
     * Impide retirar de la OV una línea que ya tiene producción iniciada o que ya
     * salió en un envío: en esos casos el producto debe cancelarse manualmente.
     */
    private function assertLineCanBeRemoved(SaleProduct $line): void
    {
        $line->loadMissing('product:id,name', 'production');

        $productionStarted = $line->production
            && ($line->production->started_at || $line->production->finished_at);

        $alreadyShipped = DB::table('shipment_products')
            ->join('shipments', 'shipments.id', '=', 'shipment_products.shipment_id')
            ->where('shipment_products.sale_product_id', $line->id)
            ->where('shipments.status', 'Enviado')
            ->exists();

        if (!$productionStarted && !$alreadyShipped) {
            return;
        }

        $name = optional($line->product)->name ?? 'Producto';

        throw ValidationException::withMessages([
            'quote' => "No se puede retirar \"{$name}\" de la orden porque ya tiene producción iniciada o un envío registrado. Cancélalo manualmente antes de actualizar.",
        ]);
    }

    /**
     * Vincula al cliente los productos nuevos de la cotización (creando en el
     * catálogo los que fueron capturados a mano) y registra su precio.
     *
     * @param  array<int, int|null>  $customBrands
     */
    private function linkNewProductsToClient(Sale $sale, Quote $latest, array $customBrands, ?User $user): int
    {
        if (!$sale->branch) {
            return 0;
        }

        $targetBranch = $this->branchGroups->getProductTargetBranch($sale->branch);
        $linkedProductIds = $this->linkedProductIds($sale->branch);
        $linked = 0;

        $lines = $latest->quoteProducts()
            ->where('customer_approval_status', 'Aprobado')
            ->with('product')
            ->get();

        foreach ($lines as $line) {
            if ($line->product_id && $linkedProductIds->contains($line->product_id)) {
                continue;
            }

            $product = $line->product;

            if (!$product) {
                $product = $this->createProductFromCustomLine($line, $latest, $customBrands[$line->id] ?? null);
            }

            $targetBranch->products()->syncWithoutDetaching([$product->id]);
            $this->registerClientPriceIfMissing($targetBranch, $product, $line, $latest, $user);

            $linkedProductIds->push($product->id);
            $linked++;
        }

        return $linked;
    }

    /**
     * Registra en el catálogo un producto capturado a mano en la cotización.
     */
    private function createProductFromCustomLine($line, Quote $quote, ?int $brandId): Product
    {
        $brandId = $brandId ?: Brand::firstOrCreate(['name' => MuestraProductService::DEFAULT_BRAND_NAME])->id;

        $product = Product::create([
            'name' => $line->custom_name ?: 'Producto sin nombre',
            'code' => $this->generateProductCode(),
            'product_type' => 'Producto',
            'brand_id' => $brandId,
            'cost' => (float) ($line->custom_cost ?? 0),
            'base_price' => (float) $line->unit_price,
            'base_price_updated_at' => now(),
            'currency' => $quote->currency ?: 'MXN',
            'is_sellable' => true,
            'is_purchasable' => true,
            'is_used_as_component' => false,
            'measure_unit' => $line->custom_measure_unit ?: 'Pieza(s)',
            'min_quantity' => 1,
        ]);

        $product->storages()->create([
            'quantity' => 0,
            'location' => null,
        ]);

        if ($line->hasMedia('custom_product_images')) {
            $line->getFirstMedia('custom_product_images')->copy($product, 'images');
        }

        // La línea queda ligada al producto real para no duplicarlo en próximas ediciones.
        $line->update([
            'product_id' => $product->id,
            'custom_name' => null,
            'custom_cost' => null,
            'custom_measure_unit' => null,
        ]);

        return $product;
    }

    private function registerClientPriceIfMissing(Branch $branch, Product $product, $line, Quote $quote, ?User $user): void
    {
        $hasActivePrice = BranchPriceHistory::where('branch_id', $branch->id)
            ->where('product_id', $product->id)
            ->whereNull('valid_to')
            ->exists();

        if ($hasActivePrice) {
            return;
        }

        BranchPriceHistory::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'user_id' => $user?->id,
            'currency' => $quote->currency ?: 'MXN',
            'price' => (float) $line->unit_price,
            'valid_from' => now(),
            'valid_to' => null,
        ]);
    }

    /**
     * IDs de producto que ya forman parte del catálogo del cliente (incluye el
     * grupo de sucursales y la matriz, igual que el selector de productos).
     */
    private function linkedProductIds(Branch $branch): \Illuminate\Support\Collection
    {
        $branchIds = $this->branchGroups->getRelatedBranchIds($branch);

        return DB::table('branch_product')
            ->whereIn('branch_id', $branchIds)
            ->pluck('product_id')
            ->unique()
            ->values();
    }

    private function generateProductCode(): string
    {
        do {
            $code = 'COT-' . strtoupper(Str::random(6));
        } while (Product::where('code', $code)->exists());

        return $code;
    }
}
