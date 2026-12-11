<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\ProductionCost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Exports\CatalogProductPricesExport;
use App\Exports\CatalogProductPricesExportABC;
use App\Exports\CatalogProductPricesExportPriceABC;
use App\Models\Branch;
use App\Models\SaleProduct;
use App\Models\StockShortage;
use App\Models\StockMovement;
use App\Models\Storage;
use App\Services\MuestraProductService;
use App\Services\SaleStockService;
use Maatwebsite\Excel\Facades\Excel;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // 'Producto' como valor por defecto en lugar de 'Catálogo'
        $productType = $request->input('product_type', 'Producto'); 
        $familyId = $request->input('family_id');
        $searchTerm = $request->input('search');
        $withShortages = $request->boolean('with_shortages');

        // Iniciar la consulta base para el index (sin baseProducts() todavía)
        $query = Product::query()
            ->with([
                'storages:id,storable_id,storable_type,quantity,location', 
                'brand:id,name', 
                'media'
            ]);

        if ($productType === 'Obsoleto') {
            // NO usamos baseProducts() para incluir variantes que fueron marcadas como obsoletas de forma individual.
            $query->obsolete()
                  ->with(['variants' => function ($q) {
                      $q->with(['media', 'storages', 'brand']);
                  }]); 
        } else {
            // Usamos baseProducts() para listar solo los padres en la tabla principal,
            // y en la relación 'variants' aplicamos active() para que NO devuelva las variantes obsoletas.
            $query->baseProducts()
                  ->active()
                  ->ofType($productType)
                  ->with(['variants' => function ($q) {
                      $q->active()->with(['media', 'storages', 'brand']);
                  }]); 
        }

        if ($familyId) {
            $query->where('product_family_id', $familyId);
        }

        // Solo productos con piezas pendientes de rebajar (las propias o las de sus variantes).
        if ($withShortages) {
            $query->where(function ($q) {
                $q->whereHas('shortages', fn ($shortageQuery) => $shortageQuery->pending())
                  ->orWhereHas('variants.shortages', fn ($shortageQuery) => $shortageQuery->pending());
            });
        }

        if ($searchTerm) {
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('code', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('id', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('material', 'LIKE', "%{$searchTerm}%")
                  ->orWhereHas('brand', function ($brandQuery) use ($searchTerm) {
                      $brandQuery->where('name', 'LIKE', "%{$searchTerm}%");
                  })
                  // Si el término coincide con una variante/personalización, se muestra
                  // su producto padre (el index solo lista productos base).
                  ->orWhereHas('variants', function ($variantQuery) use ($searchTerm) {
                      $variantQuery->where(function ($v) use ($searchTerm) {
                          $v->where('name', 'LIKE', "%{$searchTerm}%")
                            ->orWhere('code', 'LIKE', "%{$searchTerm}%")
                            ->orWhere('id', 'LIKE', "%{$searchTerm}%");
                      });
                  });
            });
        }

        $products = $query->latest('id')->paginate(20)->withQueryString();

        // Adeudos (faltantes) de órdenes de venta de los productos listados y sus variantes.
        $pendingShortageProductIds = $products->getCollection()
            ->flatMap(fn (Product $item) => collect([$item->id])->merge($item->variants->pluck('id')));

        return Inertia::render('CatalogProduct/Index', [
            'products' => $products,
            'filters' => $request->only(['product_type', 'family_id', 'search', 'with_shortages']),
            'product_families' => ProductFamily::all(),
            'pending_shortages' => $this->pendingShortagesForIds($pendingShortageProductIds),
        ]);
    }

    public function create()
    {
        $lastProduct = Product::latest('id')->first();
        $consecutive = $lastProduct ? $lastProduct->id + 1 : 1;

        $brands = Brand::get();
        $product_families = ProductFamily::get();
        $production_processes = ProductionCost::where('is_active', true)->get(['id', 'name', 'cost', 'estimated_time_seconds']);
        
        // Componentes son solo los que tienen el flag activado
        $components = Product::where('is_used_as_component', true)->whereNull('archived_at')->get(['id', 'name']);
        
        // Obtenemos los padres para poder asignarlos como "variantes" 
        $parents = Product::baseProducts()
            ->whereNull('archived_at') // Corrección: Excluir padres obsoletos
            ->with('media')
            ->get([
                'id', 'name', 'code', 'product_family_id', 'brand_id', 'material', 
                'measure_unit', 'currency', 'base_price', 'cost', 'is_sellable', 
                'is_purchasable', 'is_used_as_component'
            ]);

        return inertia('CatalogProduct/Create', [
            'brands' => $brands,
            'product_families' => $product_families,
            'production_processes' => $production_processes,
            'components' => $components,
            'parents' => $parents,
            'consecutive' => $consecutive,
        ]);
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|unique:products,code',
            'product_type_key' => 'required|string|in:P,I', // P: Producto, I: Insumo
            
            // Flags booleanos
            'is_sellable' => 'boolean',
            'is_purchasable' => 'boolean',
            'is_used_as_component' => 'boolean',
            'requires_director_approval' => 'boolean',
            'parent_id' => 'nullable|exists:products,id',

            'currency' => [
                'nullable',
                'required_if:is_sellable,true',
                'string',
            ],
            'caracteristics' => 'nullable|string',
            'cost' => 'required|numeric|max:99999',
            'base_price' => [
                'nullable',
                'required_if:is_sellable,true',
                'numeric',
                'min:0',
            ],
            'brand_id' => 'nullable|required_if:product_type_key,P|exists:brands,id',
            'brand_name' => 'nullable|required_if:product_type_key,I|string|max:255',
            'product_family_id' => 'nullable|required_if:product_type_key,P|exists:product_families,id',
            'material' => 'nullable|required_if:product_type_key,P|string',
            'measure_unit' => 'nullable|string|max:100',
            'min_quantity' => 'nullable|integer|min:0',
            'max_quantity' => 'nullable|integer|min:0|gte:min_quantity',
            'is_circular' => 'nullable|boolean',
            'width' => 'nullable|numeric|min:0',
            'large' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
            'diameter' => 'nullable|numeric|min:0',
            'media' => 'nullable|array|max:3',
            'media.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'components' => [
                'nullable',
                'array',
                Rule::when(fn ($input) => $input->hasComponents === true, ['min:2']),
            ],
            'components.*.product_id' => 'required_with:components|exists:products,id',
            'components.*.quantity' => 'required_with:components|numeric|min:1',
            'production_processes' => 'nullable|array',
            'production_processes.*.process_id' => 'required_with:production_processes|exists:production_costs,id',
        ]);

        if ($validatedData['product_type_key'] === 'I') {
            $brand = \App\Models\Brand::firstOrCreate(['name' => $validatedData['brand_name']]);
            $validatedData['brand_id'] = $brand->id;
            unset($validatedData['brand_name']);
            $validatedData['product_family_id'] = null;
            $validatedData['material'] = null;
        }

        $productTypes = ['P' => 'Producto', 'I' => 'Insumo'];
        $materials = [
            'M'   => 'METAL', 'PLS' => 'PLASTICO', 'PL'  => 'PIEL DE LUJO',
            'O'   => 'ORIGINAL', 'L'   => 'LUJO', 'P'   => 'PIEL', 'ZK'  => 'ZAMAK',
            'SCH' => 'SOLIDCHROME', 'MM'  => 'MICROMETAL', 'FCH' => 'FLEXCHROME', 'AL'  => 'ALUMINIO',
            'ES'  => 'ESTIRENO', 'ABS' => 'ABS', 'PVC' => 'PVC', 'T'   => 'TELA', 'CAU' => 'CAUCHO',
            'VPL' => 'VINILPIEL', 'FC' => 'FIBRA DE CARBONO', 'OV' => 'OVERLAY', 'AC' => 'ACERO', 'FDC' => 'FIBRA DSE CARBONO',
            'RS' => 'RESINA', 'ENC' => 'ENCAPSULADO', 'CDT' => 'CORTE DIAMANTE' 
        ];

        $validatedData['product_type'] = $productTypes[$validatedData['product_type_key']];
        if (isset($validatedData['material'])) {
            $validatedData['material'] = $materials[$validatedData['material']];
        }

        // ====== LÓGICA DE CÁLCULO DE COSTO ======
        $totalCost = $validatedData['cost'] ?? 0;

        if ($request->filled('components')) {
            $totalComponentsCost = 0;
            foreach ($request->input('components') as $component) {
                $totalComponentsCost += $component['cost'] * $component['quantity'];
            }
            $totalCost += $totalComponentsCost;
        }

        if ($request->filled('production_processes')) {
            $totalProcessesCost = array_sum(array_column($request->input('production_processes'), 'cost'));
            $totalCost += $totalProcessesCost;
        }
        $validatedData['cost'] = $totalCost;

        DB::beginTransaction();
        try {
            $product = Product::create(
                $validatedData 
                + [
                    'base_price_updated_at' => now(),
                ]
            );

            $product->storages()->create([
                'quantity' => $request->current_stock ?? 0,
                'location' => $request->location 
            ]);

            if ($validatedData['product_type_key'] === 'P') {
                if ($request->filled('components')) {
                    $componentsToSync = [];
                    foreach ($request->input('components') as $component) {
                        $componentsToSync[$component['product_id']] = [
                            'quantity' => $component['quantity'],
                            'cost' => $component['cost']
                        ];
                    }
                    $product->components()->sync($componentsToSync);
                }

                if ($request->filled('production_processes')) {
                    $processesToSync = [];
                    foreach ($request->input('production_processes') as $index => $process) {
                        $processesToSync[$process['process_id']] = [
                            'order' => $index + 1,
                            'cost' => $process['cost'] 
                        ];
                    }
                    $product->productionCosts()->sync($processesToSync);
                }
            }

            if ($request->hasFile('media')) {
                foreach ($request->file('media') as $file) {
                    $product->addMedia($file)->toMediaCollection('images');
                }
            }

            if ($request->filled('quote_product_id')) {
                $quoteProduct = \App\Models\QuoteProduct::find($request->quote_product_id);

                if ($quoteProduct) {
                    if ($request->boolean('copy_quote_image') && $quoteProduct->hasMedia('custom_product_images')) {
                        $mediaItem = $quoteProduct->getFirstMedia('custom_product_images');
                        $mediaItem->copy($product, 'images');
                    }

                    $quoteProduct->update([
                        'product_id' => $product->id,
                        'custom_name' => null,
                        'custom_cost' => null,
                        'custom_measure_unit' => null,
                    ]);
                }
            }

            // --- VINCULAR PRODUCTO REGISTRADO A LA PROPUESTA DE NUEVO PRODUCTO (seguimiento de muestras) ---
            if ($request->filled('new_product_proposal_id')) {
                $proposal = \App\Models\NewProductProposal::find($request->new_product_proposal_id);

                if ($proposal) {
                    // Copiar la imagen capturada en el seguimiento de muestra (si aplica).
                    if ($request->boolean('copy_quote_image') && $proposal->hasMedia('images')) {
                        $mediaItem = $proposal->getFirstMedia('images');
                        $mediaItem->copy($product, 'images');
                    }

                    $proposal->update([
                        'product_id' => $product->id,
                        'status' => 'Aprobado',
                        'approved_at' => now(),
                    ]);
                }
            }

            DB::commit();

        } catch (\Exception $e) {
            DB::rollBack();
            return Redirect::back()->with('error', 'Ocurrió un error inesperado al guardar el producto. Por favor, inténtelo de nuevo.');
        }

        return to_route('catalog-products.index')->with('success', 'Producto creado con éxito.');
    }

    public function show(Product $catalog_product)
    {
        // Si el producto es una variante (tiene un parent_id),
        // redirigir a la vista del padre pasando el id de la variante en la URL.
        if ($catalog_product->parent_id) {
            return redirect()->route('catalog-products.show', [
                'catalog_product' => $catalog_product->parent_id,
                'variant_id' => $catalog_product->id
            ]);
        }

        // Se agregaron 'variants.media', 'components.storages' y storages/movimientos de las variantes
        $catalog_product->load([
            'media',
            'brand',
            'productFamily',
            'storages.stockMovements' => function ($query) {
                $query->orderByDesc('created_at')->orderByDesc('id')->limit(20);
            },
            'components.media',
            'components.storages', 
            'productionCosts',
            'priceHistory.branch',
            'variants.media', 
            'variants.priceHistory.branch',
            'variants.storages.stockMovements' => function ($query) {
                $query->orderByDesc('created_at')->orderByDesc('id')->limit(20);
            },
        ]);

        // Los movimientos históricos no guardaron la existencia antes/después: se reconstruye.
        StockMovement::attachStockBalances(
            $catalog_product->storages->flatMap(fn ($storage) => $storage->stockMovements)->merge(
                $catalog_product->variants->flatMap(
                    fn ($variant) => $variant->storages->flatMap(fn ($storage) => $storage->stockMovements)
                )
            )
        );

        return Inertia::render('CatalogProduct/Show', [
            'product' => $catalog_product,
            'pending_shortages' => $this->pendingShortagesFor($catalog_product),
        ]);
    }

    /**
     * Historial paginado de movimientos de un almacén del producto (o de sus variantes),
     * para cargar el historial del show por lotes.
     */
    public function stockMovements(Request $request, Product $catalog_product)
    {
        abort_unless($request->user()?->checkPermissionTo('Ver almacenes'), 403);

        $validated = $request->validate([
            'storage_id' => ['required', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $catalog_product->load(['storages', 'variants.storages']);

        $storage = collect([$catalog_product])
            ->merge($catalog_product->variants)
            ->flatMap(fn ($product) => $product->storages)
            ->firstWhere('id', (int) $validated['storage_id']);

        abort_if(!$storage, 404, 'El almacén no pertenece al producto.');

        $movements = $storage->stockMovements()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        StockMovement::attachStockBalances($movements->getCollection());

        return response()->json([
            'data' => $movements->items(),
            'current_page' => $movements->currentPage(),
            'last_page' => $movements->lastPage(),
            'total' => $movements->total(),
            'has_more' => $movements->hasMorePages(),
        ]);
    }

    /**
     * Faltantes (adeudos) de órdenes de venta que aún no se han rebajado del almacén.
     * Se incluyen los del producto y los de sus variantes para que la vista pueda
     * filtrarlos según el producto que se esté consultando.
     */
    private function pendingShortagesFor(Product $product)
    {
        return $this->pendingShortagesForIds(
            collect([$product->id])->merge($product->variants->pluck('id'))
        );
    }

    /**
     * Faltantes pendientes para un conjunto de productos (incluye datos de la orden,
     * del producto vendido y del vendedor que creó la OV).
     */
    private function pendingShortagesForIds($productIds)
    {
        $productIds = collect($productIds)->unique()->values();

        if ($productIds->isEmpty()) {
            return [];
        }

        return StockShortage::with([
            'product:id,name,code,measure_unit',
            'product.media',
            'sale:id,type,branch_id,user_id,created_at',
            'sale.branch:id,name',
            'sale.user:id,name',
            'saleProduct:id,sale_id,product_id,quantity',
            'saleProduct.product:id,name,code,parent_id',
            'saleProduct.product.media',
            'saleProduct.product.parent:id,name,code',
            'saleProduct.product.parent.media',
        ])
            ->whereIn('product_id', $productIds)
            ->pending()
            ->orderBy('created_at')
            ->get()
            ->map(function (StockShortage $shortage) {
                $orderProduct = $shortage->saleProduct?->product;
                $imageUrl = $orderProduct?->getFirstMediaUrl('images')
                    ?: $orderProduct?->parent?->getFirstMediaUrl('images')
                    ?: null;

                return [
                    'id' => $shortage->id,
                    'product_id' => $shortage->product_id,
                    'product_name' => $shortage->product?->name,
                    'product_code' => $shortage->product?->code,
                    'measure_unit' => $shortage->product?->measure_unit,
                    'is_component' => (bool) $shortage->is_component,
                    'quantity' => (float) $shortage->quantity,
                    'quantity_pending' => (float) $shortage->quantity_pending,
                    'sale_folio' => $shortage->folio,
                    'sale_date' => $shortage->sale?->created_at,
                    'branch_name' => $shortage->sale?->branch?->name,
                    'seller_name' => $shortage->sale?->user?->name,
                    'order_product_name' => $orderProduct?->name,
                    'order_product_code' => $orderProduct?->code,
                    'order_product_quantity' => (float) ($shortage->saleProduct?->quantity ?? 0),
                    'order_product_image_url' => $imageUrl,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Rebaja del almacén las piezas que se debían de una orden de venta, una vez que
     * el usuario confirma la rebaja al registrar la entrada del producto.
     */
    public function resolveStockShortage(Request $request, Product $product, StockShortage $stockShortage)
    {
        abort_unless((int) $stockShortage->product_id === (int) $product->id, 404);

        try {
            $result = DB::transaction(function () use ($product, $stockShortage) {
                $shortage = StockShortage::whereKey($stockShortage->id)->lockForUpdate()->first();

                if (!$shortage || (float) $shortage->quantity_pending <= 0) {
                    return ['deducted' => 0.0, 'remaining' => 0.0, 'folio' => null];
                }

                $storage = $product->storages()->lockForUpdate()->first();

                if (!$storage || (float) $storage->quantity <= 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'No hay existencias de este producto para rebajar el adeudo.',
                    ]);
                }

                $toDeduct = min((float) $shortage->quantity_pending, (float) $storage->quantity);
                $remaining = round((float) $shortage->quantity_pending - $toDeduct, 2);

                $storage->decrement('quantity', $toDeduct);

                $folio = $shortage->folio;

                StockMovement::record([
                    'product_id' => $product->id,
                    'storage_id' => $storage->id,
                    'quantity_change' => $toDeduct,
                    'type' => 'Salida',
                    'notes' => "Rebaja de piezas pendientes de {$folio} ({$shortage->saleProduct?->product?->name})",
                ]);

                $shortage->update([
                    'quantity_pending' => max($remaining, 0),
                    'resolved_at' => $remaining <= 0 ? now() : null,
                    'resolved_by' => auth()->id(),
                ]);

                return ['deducted' => $toDeduct, 'remaining' => max($remaining, 0), 'folio' => $folio];
            });
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
            ], 422);
        }

        if ($result['deducted'] <= 0) {
            return response()->json([
                'message' => 'El adeudo ya no tiene piezas pendientes.',
            ], 422);
        }

        $message = $result['remaining'] > 0
            ? "Se rebajaron {$result['deducted']} piezas de {$result['folio']}. Quedan {$result['remaining']} pendientes."
            : "Se rebajaron {$result['deducted']} piezas de {$result['folio']}.";

        return response()->json([
            'message' => $message,
            'deducted' => $result['deducted'],
            'remaining' => $result['remaining'],
        ]);
    }

    /**
     * Sustituye las piezas pendientes de un adeudo por otro producto componente.
     *
     * Se descuenta el stock del sustituto (con su movimiento de inventario) y el
     * adeudo original se marca como resuelto por sustitución.
     */
    public function substituteStockShortage(Request $request, Product $product, StockShortage $stockShortage, SaleStockService $saleStock)
    {
        abort_unless((int) $stockShortage->product_id === (int) $product->id, 404);

        $validated = $request->validate([
            'substitute_product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        $substitute = Product::query()
            ->whereKey($validated['substitute_product_id'])
            ->where('is_used_as_component', true)
            ->whereNull('archived_at')
            ->first();

        if (!$substitute) {
            return response()->json([
                'message' => 'El producto seleccionado no está disponible como componente.',
            ], 422);
        }

        if ((int) $substitute->id === (int) $stockShortage->product_id) {
            return response()->json([
                'message' => 'Selecciona un producto distinto al que generó el adeudo.',
            ], 422);
        }

        try {
            $result = DB::transaction(function () use ($stockShortage, $substitute, $saleStock) {
                $shortage = StockShortage::whereKey($stockShortage->id)->lockForUpdate()->first();

                if (!$shortage || (float) $shortage->quantity_pending <= 0) {
                    return ['quantity' => 0.0, 'folio' => null, 'remaining' => 0.0];
                }

                return $saleStock->substitute($shortage, $substitute, auth()->id());
            });
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
            ], 422);
        }

        if ($result['quantity'] <= 0) {
            return response()->json([
                'message' => 'El adeudo ya no tiene piezas pendientes.',
            ], 422);
        }

        return response()->json([
            'message' => "Se sustituyeron {$result['quantity']} piezas de {$result['folio']} con {$substitute->name}.",
            'quantity' => $result['quantity'],
            'remaining' => $result['remaining'],
        ]);
    }

    public function edit(Product $catalog_product)
    {
        $catalog_product->load('brand', 'productFamily', 'storages', 'components', 'productionCosts', 'media');
        
        $parents = Product::baseProducts()
            ->whereNull('archived_at') // Corrección: Excluir padres obsoletos
            ->where('id', '!=', $catalog_product->id) // Evita que se asigne a sí mismo
            ->with('media')
            ->get(['id', 'name', 'code']);

        return inertia('CatalogProduct/Edit', [
            'catalog_product' => $catalog_product,
            'brands' => Brand::all(),
            'product_families' => ProductFamily::all(),
            'production_processes' => ProductionCost::all(),
            'parents' => $parents,
            'components' => Product::where('is_used_as_component', true)->whereNull('archived_at')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Product $catalog_product)
    {
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', Rule::unique('products')->ignore($catalog_product->id)],
            'product_type_key' => 'required|string|in:P,I',

            'is_sellable' => 'boolean',
            'is_purchasable' => 'boolean',
            'is_used_as_component' => 'boolean',
            'requires_director_approval' => 'boolean',
            'parent_id' => 'nullable|exists:products,id',

            'caracteristics' => 'nullable|string',
            'cost' => 'required|numeric|max:99999',
            'currency' => [
                'nullable',
                'required_if:is_sellable,true',
                'string',
            ],
            'base_price' => [
                'nullable',
                'required_if:is_sellable,true',
                'numeric',
                'min:0',
            ],
            'brand_id' => 'nullable|required_if:product_type_key,P|exists:brands,id',
            'brand_name' => 'nullable|required_if:product_type_key,I|string|max:255',
            'product_family_id' => 'nullable|required_if:product_type_key,P|exists:product_families,id',
            'material' => 'nullable|required_if:product_type_key,P|string',
            'measure_unit' => 'nullable|string|max:100',
            'min_quantity' => 'nullable|numeric|min:0',
            'max_quantity' => 'nullable|numeric|min:0|gte:min_quantity',
            'current_stock' => 'nullable|numeric|min:0',
            'is_circular' => 'nullable|boolean',
            'width' => 'nullable|numeric|min:0',
            'large' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
            'diameter' => 'nullable|numeric|min:0',
            'media' => 'nullable|array|max:3',
            'media.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'components' => [
                'nullable',
                'array',
                Rule::when(fn ($input) => $input->hasComponents === true, ['min:2']),
            ],
            'components.*.product_id' => 'required_with:components|exists:products,id',
            'components.*.quantity' => 'required_with:components|numeric|min:1',
            'production_processes' => 'nullable|array',
            'production_processes.*.process_id' => 'required_with:production_processes|exists:production_costs,id',
            'location' => 'nullable|string|max:255',
            // Bandera que confirma la conversión de un producto de muestra/regalo a producto de catálogo
            'convert_to_catalog' => 'nullable|boolean',
        ]);

        if ($validatedData['product_type_key'] === 'I') {
            $brand = \App\Models\Brand::firstOrCreate(['name' => $validatedData['brand_name']]);
            $validatedData['brand_id'] = $brand->id;
            unset($validatedData['brand_name']);
            $validatedData['product_family_id'] = null;
            $validatedData['material'] = null;
        }

        $productTypes = ['P' => 'Producto', 'I' => 'Insumo'];
        $materials = [
            'M'   => 'METAL', 'PLS' => 'PLASTICO', 'PL'  => 'PIEL DE LUJO',
            'O'   => 'ORIGINAL', 'L'   => 'LUJO', 'P'   => 'PIEL', 'ZK'  => 'ZAMAK',
            'SCH' => 'SOLIDCHROME', 'MM'  => 'MICROMETAL', 'FCH' => 'FLEXCHROME', 'AL'  => 'ALUMINIO',
            'ES'  => 'ESTIRENO', 'ABS' => 'ABS', 'PVC' => 'PVC', 'T'   => 'TELA', 'CAU' => 'CAUCHO',
            'VPL' => 'VINILPIEL', 'FC' => 'FIBRA DE CARBONO', 'OV' => 'OVERLAY', 'AC' => 'ACERO', 'FDC' => 'FIBRA DSE CARBONO',
            'RS' => 'RESINA', 'ENC' => 'ENCAPSULADO', 'CDT' => 'CORTE DIAMANTE'
        ];

        $validatedData['product_type'] = $productTypes[$validatedData['product_type_key']];
        if (isset($validatedData['material'])) {
            $validatedData['material'] = $materials[$validatedData['material']];
        }

        // --- MUESTRAS Y REGALOS ---
        // Un producto de muestra/regalo SOLO cambia a la categoría 'Producto' cuando el usuario
        // confirma la conversión (convert_to_catalog) al guardar el formulario completo.
        // Si se edita sin esa bandera, conserva su categoría original.
        if ($catalog_product->product_type === MuestraProductService::PRODUCT_TYPE) {
            if ($request->boolean('convert_to_catalog')) {
                $validatedData['product_type'] = 'Producto';
            } else {
                $validatedData['product_type'] = MuestraProductService::PRODUCT_TYPE;
                $validatedData['product_family_id'] = null;
                $validatedData['material'] = null;
            }
        }
        unset($validatedData['convert_to_catalog']);

        $totalCost = $validatedData['cost'] ?? 0;

        if ($request->filled('components')) {
            $totalComponentsCost = 0;
            foreach ($request->input('components') as $component) {
                $totalComponentsCost += $component['cost'] * $component['quantity'];
            }
            $totalCost += $totalComponentsCost;
        }

        if ($request->filled('production_processes')) {
            $totalProcessesCost = array_sum(array_column($request->input('production_processes'), 'cost'));
            $totalCost += $totalProcessesCost;
        }

        $validatedData['cost'] = $totalCost;

        if ($catalog_product->base_price != $request->base_price) {
            $validatedData['base_price_updated_at'] = now();
        }

        DB::beginTransaction();
        try {
            $catalog_product->update($validatedData);

            $storage = $catalog_product->storages()->first();
            if ($storage) {
                $previousStock = (float) $storage->quantity;
                $newStock = $request->filled('current_stock')
                    ? (float) $request->current_stock
                    : $previousStock;

                $storage->update([
                    'location' => $request->location,
                    'quantity' => $newStock
                ]);

                $this->recordStockAdjustment(
                    $catalog_product,
                    $storage,
                    $previousStock,
                    $newStock,
                    'Ajuste de stock desde el formulario de edición del producto'
                );
            }
            
            if ($validatedData['product_type_key'] !== 'P') {
                $catalog_product->components()->sync([]);
                $catalog_product->productionCosts()->sync([]);
            } else {
                $componentsToSync = [];
                if ($request->filled('components')) {
                    foreach ($request->input('components') as $component) {
                        $componentsToSync[$component['product_id']] = [
                            'quantity' => $component['quantity'],
                            'cost' => $component['cost']
                        ];
                    }
                }
                $catalog_product->components()->sync($componentsToSync);

                $processesToSync = [];
                if ($request->filled('production_processes')) {
                    foreach ($request->input('production_processes') as $index => $process) {
                        $processesToSync[$process['process_id']] = [
                            'order' => $index + 1,
                            'cost' => $process['cost'] 
                        ];
                    }
                }
                $catalog_product->productionCosts()->sync($processesToSync);
            }

            if ($request->hasFile('media')) {
                foreach ($request->file('media') as $file) {
                    $catalog_product->addMedia($file)->toMediaCollection('images');
                }
            }

            DB::commit();

        } catch (\Exception $e) {
            DB::rollBack();
            return Redirect::back()->withErrors(['message' => 'Ocurrió un error inesperado al actualizar el producto: ' . $e->getMessage()]);
        }

        return to_route('catalog-products.show', $catalog_product->id);
    }

    public function destroy(Product $catalog_product)
    {
        // Las muestras/regalos que ya forman parte de alguna Orden de Venta no se pueden
        // eliminar: la FK de sale_products borra en cascada y se perderían sus líneas.
        if ($catalog_product->product_type === MuestraProductService::PRODUCT_TYPE
            && SaleProduct::where('product_id', $catalog_product->id)->exists()) {
            return back()->withErrors([
                'delete' => 'No se puede eliminar "' . $catalog_product->name . '" porque está incluido en una Orden de Venta.',
            ]);
        }

        $catalog_product->delete();

        return back();
    }

    public function massiveDelete(Request $request)
    {
        foreach ($request->ids as $id) {
            $product = Product::find($id);
            $product?->delete();
        }
    }

    public function searchRawMaterial(Request $request)
    {
        $query = $request->input('query');

        $rawMaterials = Product::where('is_used_as_component', true)
                            ->whereNull('archived_at') // Corrección: Excluir componentes obsoletos
                            ->where('name', 'LIKE', "%{$query}%")
                            ->select('id', 'name') 
                            ->limit(10)
                            ->get();

        return response()->json($rawMaterials);
    }

    public function getMatches(Request $request)
    {
        $query = $request->input('query');

        $catalog_products = Product::with('media')
            ->whereNull('archived_at') // Corrección: Excluir de la búsqueda general los obsoletos
            ->latest()
            ->select(['id', 'brand_id', 'code', 'name', 'cost', 'material', 'archived_at']) 
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                ->orWhere('code', 'like', "%{$query}%")
                ->orWhere('material', 'like', "%{$query}%")
                ->orWhereHas('brand', function ($brandQuery) use ($query) {
                    $brandQuery->where('name', 'like', "%{$query}%");
                });
            })
            ->get();

        return response()->json(['items' => $catalog_products], 200);
    }

    public function getProductMedia(Product $product)
    {
        $product->load(['media', 'storages', 'components.media', 'components.storages']);

        return response()->json(compact('product'));
    }

    public function findSimilar(Request $request): JsonResponse
    {
        $baseCode = $request->input('base_code');

        $similarProducts = Product::where('code', 'LIKE', $baseCode . '-%')
            ->whereNull('archived_at') // Corrección: Excluir sugerencias obsoletas
            ->with('media')
            ->get(['id', 'name', 'code', 'caracteristics']);

        return response()->json($similarProducts);
    }

    public function fetchProducts(Request $request)
    {   
        $productType = $request->params['product_type'];
        
        $products = Product::where('product_type', $productType)
            ->whereNull('archived_at') // Corrección: Traer sólo productos activos
            ->get(['id', 'name', 'code']);

        return response()->json($products);
    }

    public function handleStockMovement(Request $request, Product $product)
    {
        $validated = $request->validate([
            'quantity' => 'required|numeric|min:0.01',
            'type' => 'required|in:Entrada,Salida',
            'notes' => 'nullable|string|max:500',
        ]);

        $storage = $product->storages()->first();
        
        if (!$storage) {
            return back()->withErrors(['message' => 'El producto no tiene un almacén asociado.']);
        }
        
        if ($validated['type'] === 'Salida' && $storage->quantity < $validated['quantity']) {
            throw ValidationException::withMessages([
                'quantity' => 'No hay existencias suficientes para realizar la salida. Stock actual: ' . $storage->quantity,
            ]);
        }
            $quantityChange = $validated['quantity'];

            if ($validated['type'] === 'Entrada') {
                $storage->increment('quantity', $quantityChange);
            } else {
                $storage->decrement('quantity', $quantityChange);
            }

            StockMovement::record([
                'product_id' => $product->id,
                'storage_id' => $storage->id,
                'quantity_change' => $quantityChange,
                'type' => $validated['type'],
                'notes' => $validated['notes'],
            ]);
    }

    /**
     * Registra la entrada o salida provocada por capturar directamente la existencia
     * nueva del producto en un formulario de edición. Debe llamarse después de
     * actualizar el almacén, porque el movimiento toma la existencia posterior de ahí.
     */
    private function recordStockAdjustment(
        Product $product,
        Storage $storage,
        float $previousStock,
        float $newStock,
        string $notes
    ): void
    {
        $difference = round($newStock - $previousStock, 2);

        if ($difference === 0.0) {
            return;
        }

        StockMovement::record([
            'product_id' => $product->id,
            'storage_id' => $storage->id,
            'quantity_change' => abs($difference),
            'type' => $difference > 0 ? 'Entrada' : 'Salida',
            'notes' => $notes,
        ]);
    }

    public function markAsObsolet(Product $product)
    {
        if ( $product->archived_at ) {
            $product->update(['archived_at' => null]);
        } else {
            $product->update(['archived_at' => now()]);
        }
    }

    // =======================================================
    // --- CATEGORÍA "MUESTRAS Y REGALOS" ---
    // Productos simples (nombre, imagen, descripción y stock) que se usan en las
    // órdenes de venta de tipo muestra/regalo y no requieren cliente asignado.
    // =======================================================

    /**
     * Crea un producto de la categoría "Muestras y regalos".
     */
    public function storeMuestra(Request $request, MuestraProductService $muestraProductService)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'current_stock' => 'nullable|numeric|min:0',
            'media' => 'nullable|array|max:1',
            'media.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $product = $muestraProductService->create(
            $validated['name'],
            $validated['description'] ?? null,
            $validated['current_stock'] ?? 0
        );

        if ($request->hasFile('media')) {
            foreach ($request->file('media') as $file) {
                $product->addMedia($file)->toMediaCollection('images');
            }
        }

        return back()->with('success.flash', 'Muestra/regalo registrado correctamente.');
    }

    /**
     * Actualiza nombre, descripción, imagen y stock de un producto de muestra/regalo.
     */
    public function updateMuestra(Request $request, Product $catalog_product)
    {
        abort_unless($catalog_product->product_type === MuestraProductService::PRODUCT_TYPE, 404);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'current_stock' => 'nullable|numeric|min:0',
            'media' => 'nullable|array|max:1',
            'media.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $catalog_product->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        // Stock disponible (primer almacén del producto)
        $newStock = (float) ($validated['current_stock'] ?? 0);
        $notes = 'Ajuste de stock desde el formulario de edición de la muestra/regalo';

        $stockStorage = $catalog_product->storages()->first();
        if ($stockStorage) {
            $previousStock = (float) $stockStorage->quantity;
            $stockStorage->update(['quantity' => $newStock]);
            $this->recordStockAdjustment($catalog_product, $stockStorage, $previousStock, $newStock, $notes);
        } else {
            $createdStorage = $catalog_product->storages()->create(['quantity' => $newStock]);
            $this->recordStockAdjustment($catalog_product, $createdStorage, 0, $newStock, $notes);
        }

        // La imagen nueva reemplaza a la anterior
        if ($request->hasFile('media')) {
            $catalog_product->clearMediaCollection('images');

            foreach ($request->file('media') as $file) {
                $catalog_product->addMedia($file)->toMediaCollection('images');
            }
        }

        return back()->with('success.flash', 'Muestra/regalo actualizado correctamente.');
    }

    public function massiveObsolet(Request $request)
    {
        $request->validate(['ids' => 'required|array']);

        $products = Product::whereIn('id', $request->ids)->get();

        foreach ($products as $product) {
            if ($product->archived_at) {
                $product->archived_at = null;
            } else {
                $product->archived_at = now();
            }
            $product->save();
        }

        return redirect()->back()->with('message', 'Los productos seleccionados han sido actualizados.');
    }

    /**
     * Desvincula una o varias variantes de su producto padre para convertirlas en productos
     * independientes (productos padre), conservando lo que heredaban: componentes, procesos
     * de producción e imagen.
     */
    public function detachVariants(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:products,id',
        ]);

        $variants = Product::whereIn('id', $validated['ids'])
            ->whereNotNull('parent_id')
            ->with(['parent.components', 'parent.productionCosts', 'components', 'productionCosts'])
            ->get();

        if ($variants->isEmpty()) {
            return back()->withErrors(['variants' => 'Las variantes seleccionadas ya no pertenecen a un producto padre.']);
        }

        DB::transaction(function () use ($variants) {
            foreach ($variants as $variant) {
                $parent = $variant->parent;

                if ($parent) {
                    if ($variant->components->isEmpty() && $parent->components->isNotEmpty()) {
                        $variant->components()->sync(
                            $parent->components->mapWithKeys(fn ($component) => [
                                $component->id => [
                                    'quantity' => $component->pivot->quantity,
                                    'cost' => $component->pivot->cost,
                                ],
                            ])->all()
                        );
                    }

                    if ($variant->productionCosts->isEmpty() && $parent->productionCosts->isNotEmpty()) {
                        $variant->productionCosts()->sync(
                            $parent->productionCosts->mapWithKeys(fn ($process) => [
                                $process->id => [
                                    'order' => $process->pivot->order,
                                    'cost' => $process->pivot->cost,
                                ],
                            ])->all()
                        );
                    }

                    // Si la variante no tiene imagen propia, conservar la que mostraba desde el padre.
                    if (! $variant->media()->exists() && $parent->media()->exists()) {
                        $parentMedia = $parent->getFirstMedia();

                        if ($parentMedia) {
                            $parentMedia->copy($variant, $parentMedia->collection_name);
                        }
                    }

                    // Datos descriptivos que la variante pudiera tener vacíos y antes tomaba del padre.
                    $variant->fill(array_filter([
                        'brand_id' => $variant->brand_id ?: $parent->brand_id,
                        'product_family_id' => $variant->product_family_id ?: $parent->product_family_id,
                        'material' => $variant->material ?: $parent->material,
                        'measure_unit' => $variant->measure_unit ?: $parent->measure_unit,
                        'currency' => $variant->currency ?: $parent->currency,
                    ], fn ($value) => $value !== null));
                }

                $variant->parent_id = null;
                $variant->save();
            }
        });

        $count = $variants->count();

        return back()->with('success', $count === 1
            ? 'La variante ahora es un producto independiente.'
            : "{$count} variantes ahora son productos independientes.");
    }

    public function simpleUpdate(Request $request, Product $product)
    {
        $request->validate([
            'base_price' => 'required|numeric|min:0',
        ]);

        $product->update([
            'base_price' => $request->base_price,
            'base_price_updated_at' => now(),
        ]);
    }

    /**
     * Actualiza los límites de stock (mínimo y máximo) de un producto
     * desde la columna de stock del index de productos.
     */
    public function updateStockLimits(Request $request, Product $product)
    {
        $request->validate([
            'min_quantity' => 'nullable|numeric|min:0',
            'max_quantity' => 'nullable|numeric|min:0|gte:min_quantity',
        ]);

        $product->update([
            'min_quantity' => $request->min_quantity ?? null,
            'max_quantity' => $request->max_quantity ?? null,
        ]);

        return response()->json([
            'message' => 'Límites de stock actualizados correctamente.',
            'product' => [
                'id' => $product->id,
                'min_quantity' => $product->min_quantity,
                'max_quantity' => $product->max_quantity,
            ],
        ]);
    }

    public function pricesReport()
    {
        $catalog_products = Product::where('product_type', 'Producto')
            ->where('is_sellable', true)
            ->whereNull('archived_at') // Este ya lo tenías correctamente filtrado
            ->with([
                'media',
                'priceHistory' => function ($query) {
                    $query->whereNull('valid_to')->with('branch:id,name'); 
                }
            ])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'cost', 'base_price']);

        return inertia('CatalogProduct/PricesReport', compact('catalog_products'));
    }
    
    public function exportExcel()
    {
        return Excel::download(new CatalogProductPricesExportPriceABC, 'catalogo_precios.xlsx');
    }

    public function exportExcelABC()
    {
        return Excel::download(new CatalogProductPricesExportABC, 'catalogo_precios_ABC_clientes_nuevos.xlsx');
    }

    public function fetchProductsList()
    {
        $type = request('type');

        // Productos que se usan como componente, para el selector de sustitución de adeudos.
        if (request()->boolean('components_only')) {
            $products = Product::query()
                ->where('is_used_as_component', true)
                ->whereNull('archived_at')
                ->select(['id', 'name', 'code', 'measure_unit'])
                ->with(['storages:id,storable_id,storable_type,quantity', 'media'])
                ->orderBy('name')
                ->get()
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'code' => $product->code,
                    'measure_unit' => $product->measure_unit,
                    'stock' => (float) $product->storages->sum('quantity'),
                    'image_url' => $product->getFirstMediaUrl('images') ?: null,
                ])
                ->values();

            return response()->json($products);
        }

        if ( $type === 'Todos' ) {
            $products = Product::query()
                ->whereNull('parent_id') // Solo productos "padre"
                ->whereNull('archived_at') // Corrección: Ocultar obsoletos
                ->where('product_type', '!=', MuestraProductService::PRODUCT_TYPE) // Las muestras/regalos no son productos padre
                ->select('id', 'name')
                ->orderBy('name')
                ->get();
        } else {
            $products = Product::query()
                ->whereNull('archived_at') // Corrección: Ocultar obsoletos
                ->select('id', 'name')
                ->where('product_type', $type)
                ->orderBy('name')
                ->get();
        }

        return response()->json($products);
    }

    public function massiveUpdate(Request $request)
    {
        $materialMap = $this->getMaterialMap();
        $productTypesMap = ['P' => 'Producto', 'I' => 'Insumo']; 
        
        $validatedData = $request->validate([
            'products' => 'required|array|min:1',
            'products.*.id' => 'required|exists:products,id',
            'products.*.product_type_key' => 'nullable|in:P,I', 
            'products.*.product_family_id' => 'nullable|exists:product_families,id',
            'products.*.material' => ['nullable', 'string', Rule::in(array_keys($materialMap))],
            'products.*.is_used_as_component' => 'present|boolean',
            'products.*.is_sellable' => 'present|boolean',
            'products.*.is_purchasable' => 'present|boolean',
            'products.*.requires_director_approval' => 'present|boolean',
            'products.*.parent_id' => 'nullable|exists:products,id',
            'products.*.name' => 'nullable|string|max:255',
        ]);
    
        DB::beginTransaction();
        try {
            foreach ($validatedData['products'] as $productData) {
                $product = Product::with('brand', 'productFamily')->find($productData['id']);
                if (!$product) continue;
    
                $updateData = [
                    'product_family_id' => $productData['product_family_id'],
                    'is_used_as_component' => $productData['is_used_as_component'],
                    'is_sellable' => $productData['is_sellable'],
                    'is_purchasable' => $productData['is_purchasable'],
                    'requires_director_approval' => $productData['requires_director_approval'],
                    'parent_id' => $productData['parent_id'] ?? null,
                    'material' => isset($productData['material']) ? $materialMap[$productData['material']] : null,
                ];

                if (!empty($productData['name'])) {
                    $updateData['name'] = $productData['name'];
                }

                if (isset($productData['product_type_key'])) {
                    $newType = $productTypesMap[$productData['product_type_key']];
                    $updateData['product_type'] = $newType;
                    
                    if ($productData['product_type_key'] === 'I') {
                        $updateData['product_family_id'] = null;
                        $updateData['material'] = null;
                    }
                }
                
                $product->update($updateData);
    
                $product->refresh(); 
    
                $type = $product->product_type === 'Producto' ? 'P' : 'I';
                
                if ($type === 'P') {
                    $id = $product->id;
                    $family = $product->productFamily->key ?? '';
                    $materialKey = isset($productData['material']) 
                        ? $productData['material'] 
                        : (array_search($product->material, $materialMap) ?: '');
                    
                    $brand = $product->brand ? strtoupper(substr($product->brand->name, 0, 3)) : '';
        
                    $newCode = "{$family}-{$materialKey}-{$brand}-{$id}";
                    $product->update(['code' => $newCode]);
                }
            }
    
            DB::commit();
    
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['massive_update' => 'Ocurrió un error al actualizar los productos: ' . $e->getMessage()]);
        }
    
        return redirect()->route('catalog-products.index')->with('success', 'Productos actualizados correctamente.');
    }

    public function searchParents(Request $request)
    {
        $query = $request->input('query');

        $parents = Product::query()
            ->select(['id', 'name', 'code'])
            ->whereNull('archived_at') // Corrección: Excluir padres obsoletos de las búsquedas en vivo
            ->where('product_type', '!=', 'Insumo') // Evitamos que traiga insumos
            ->where('product_type', '!=', MuestraProductService::PRODUCT_TYPE) // Ni muestras/regalos
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('code', 'like', "%{$query}%");
            })
            ->limit(50)
            ->get();

        return response()->json(['items' => $parents], 200);
    }

    private function getMaterialMap()
    {
        return [
            'M'   => 'METAL', 'PLS' => 'PLASTICO', 'PL'  => 'PIEL DE LUJO', 'O'   => 'ORIGINAL',
            'L'   => 'LUJO', 'P'   => 'PIEL', 'ZK'  => 'ZAMAK', 'SCH' => 'SOLIDCHROME',
            'MM'  => 'MICROMETAL', 'FCH' => 'FLEXCHROME', 'AL'  => 'ALUMINIO', 'ES'  => 'ESTIRENO',
            'ABS' => 'ABS', 'PVC' => 'PVC', 'T'   => 'TELA', 'CAU' => 'CAUCHO', 'VPL' => 'VINILPIEL', 'FC' => 'FIBRA DE CARBONO',
        ];
    }
}