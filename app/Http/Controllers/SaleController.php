<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchPriceHistory;
use App\Models\InvoiceCancellationRequest;
use App\Models\NewProductProposal;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteProduct;
use App\Models\Sale;
use App\Models\SaleInvoiceDocument;
use App\Models\SampleTracking;
use App\Models\Shipment;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Storage;
use App\Models\User;
use App\Notifications\BillingNotification;
use App\Notifications\SaleAuthorizedNotification;
use App\Notifications\SaleBillingUpdateNotification;
use App\Services\BranchGroupService;
use App\Services\MuestraProductService;
use App\Services\SaleQuoteUpdateService;
use App\Services\SaleStockService;
use App\Services\SaleTestigoService;
use App\Services\SaleTimelineService;
use App\Services\ShippingRateSuggestionService;
use App\Traits\RecordsAuthorizationAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use App\Jobs\CheckLowStockAndNotifyJob; // AGREGADO: Job para revisar stock y notificar si está por debajo del minimo permitido

class SaleController extends Controller
{
    use RecordsAuthorizationAudit;

    private const DOWNLOADABLE_MEDIA_COLLECTIONS = [
        'production_testigo_product',
        'production_testigo_packaging',
        'production_testigo_folio',
        'shipment-evidence',
        'shipment-received-evidence',
        'shipment-oc-wait-evidence',
        'oce_request_evidence',
        'pre_invoice_review_evidence',
    ];

    public function __construct(
        private BranchGroupService $branchGroups,
        private SaleStockService $saleStock,
        private SaleQuoteUpdateService $quoteUpdates
    ) {
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        // Por defecto el toggle "Mías/Todas" inicia en "Todas" solo para Super
        // Administradores; para el resto inicia en "Mías". Un valor explícito en
        // la URL (view=all|mias) siempre tiene prioridad.
        $defaultView = $user->hasRole('Super Administrador') ? 'all' : 'mias';
        $view = $request->query('view', $defaultView);

        // El parámetro 'mias' fuerza a mostrar solo las del usuario.
        $showAll = $view !== 'mias' && $user->hasPermissionTo('Ver todas las ventas');
        $filterPending = $request->query('filter') === 'pending'; // Pendiente de seguimiento (autorizadas)
        $filterPendingAuth = $request->query('filter') === 'pending_authorization'; // Pendiente por autorizar

        $query = Sale::query();

        if (!$showAll) {
            $query->where('user_id', Auth::id());
        }

        // Filtro: Pendiente de seguimiento (autorizadas)
        if ($filterPending) {
            $query->where('status', 'Autorizada');
        }

        // Filtro: Pendiente por autorizar. Se usa 'authorized_at' (y no el estatus)
        // porque el contador del dashboard cuenta las órdenes sin autorizar y una
        // orden puede avanzar de estatus sin haberse autorizado.
        if ($filterPendingAuth) {
            $query->whereNull('authorized_at');
        }

        // AGREGADO: 'productExchanges.returnedProduct:id,name' y 'productExchanges.newProduct:id,name'
        // para tener la info del tooltip sin cargar toda la base de datos.
        $sales = $query->with([
                        'user:id,name', 
                        'branch:id,name', 
                        'saleProducts.product:id,name,cost', 
                        'invoice:id,folio,sale_id',
                        'quote:id,root_quote_id', // Para obtener el root_quote_id de la cotización padre
                        'productExchanges.returnedProduct:id,name',
                        'productExchanges.newProduct:id,name',
                        // Datos del checklist de avance: testigos/OCE, facturas y producción.
                        'media',
                        'invoiceDocuments',
                        'productions.tasks',
                        'shipments' => function ($shipmentQuery) {
                            $shipmentQuery->select('id', 'sale_id', 'status', 'shipping_company', 'tracking_guide', 'promise_date')
                                ->with('media');
                        },
                    ])
                    ->select('id', 'currency', 'branch_id', 'quote_id', 'user_id', 'invoice_id', 'type', 'status', 'oce_status', 'total_amount', 'created_at', 'is_high_priority', 'authorized_user_name', 'authorized_at', 'pre_invoice_folio', 'stamped_invoice_folio', 'billing_status', 'promise_date')
                    ->latest() 
                    ->paginate(15) 
                    ->withQueryString();

        // Para cada venta con cotización, obtenemos el root_quote_id (para mostrar el folio padre)
        // y el ID de la versión activa más reciente (para el enlace).
        $quoteIds = $sales->pluck('quote_id')->unique()->filter();
        if ($quoteIds->isNotEmpty()) {
            $quotesData = Quote::whereIn('id', $quoteIds)
                ->select('id', 'root_quote_id')
                ->get()
                ->keyBy('id');

            // Obtener los root_quote_id únicos y buscar su versión activa
            $rootIds = $quotesData->pluck('root_quote_id')->unique()->filter();
            $activeVersions = collect();
            if ($rootIds->isNotEmpty()) {
                $activeVersions = Quote::whereIn('root_quote_id', $rootIds)
                    ->where('is_active', true)
                    ->select('id', 'root_quote_id')
                    ->orderBy('version', 'desc')
                    ->get()
                    ->keyBy('root_quote_id');
            }

            $sales->each(function ($sale) use ($quotesData, $activeVersions) {
                if ($sale->quote_id && isset($quotesData[$sale->quote_id])) {
                    $rootId = $quotesData[$sale->quote_id]->root_quote_id;
                    $sale->quote_root_id = $rootId;                       // Para mostrar COT-{root}
                    $sale->quote_active_id = $activeVersions->get($rootId)?->id ?? $sale->quote_id; // Para el enlace
                }
            });
        }

        // Seguimiento de muestra vinculado (para órdenes de tipo muestra/regalo: MUE-xxxx)
        $sampleTrackingBySale = SampleTracking::whereIn('sale_id', $sales->pluck('id'))
            ->select('id', 'sale_id', 'status', 'will_be_returned')
            ->get()
            ->keyBy('sale_id');

        $sales->each(function ($sale) use ($sampleTrackingBySale) {
            $tracking = $sampleTrackingBySale->get($sale->id);
            $sale->sample_tracking_id = $tracking?->id;
            $sale->sample_tracking_status = $tracking?->status;
            $sale->sample_tracking_will_be_returned = $tracking?->will_be_returned;
        });
        
        return Inertia::render('Sale/Index', [
            'sales' => $sales,
            'filters' => [
                'view' => $view,
                'filter' => $request->query('filter'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $request->validate([
            'quote_id' => 'nullable|integer|exists:quotes,id',
            'sample_tracking_id' => 'nullable|integer|exists:sample_trackings,id',
        ]);

        $quoteToConvertId = intval($request->input('quote_id'));

        // La Orden de Venta de muestra/regalo solo puede crearse desde un seguimiento autorizado.
        if ($request->input('sample_tracking_id')
            && !SampleTracking::whereKey($request->input('sample_tracking_id'))->whereNotNull('authorized_at')->exists()) {
            throw ValidationException::withMessages([
                'sample_tracking_id' => 'El seguimiento de muestra debe estar autorizado antes de crear su Orden de Venta.',
            ]);
        }

        // --- ORDEN DE MUESTRA/REGALO: datos del seguimiento de muestra (para prellenar el form) ---
        $sampleTrackingData = $this->getSampleTrackingDataForSale($request->input('sample_tracking_id'));

        $branches = Branch::select('id', 'name', 'account_manager_id')
            ->with(['contacts', 'accountManager:id,name'])
            ->get();

        // Excluir familias de cotizaciones donde ALGUNA versión ya tiene OV vinculada
        $familiesWithSale = Quote::whereNotNull('sale_id')->pluck('root_quote_id')->unique()->filter();

        $quotes = Quote::where('authorized_at', '!=', null)
                    ->latest()
                    ->where('is_active', true)
                    ->where('status', 'Aceptada')
                    ->when($familiesWithSale->isNotEmpty(), function ($q) use ($familiesWithSale) {
                        $q->whereNotIn('root_quote_id', $familiesWithSale);
                    })
                    ->select('id', 'branch_id', 'sale_id')
                    ->with('branch:id,name')
                    ->take(100)
                    ->get();
        
        // MODIFICACIÓN: Cargar productos padre (parent_id es null) junto con sus variantes y multimedia
        $catalog_products = Product::whereNull('parent_id')
                    ->whereNull('archived_at')
                    ->with(['variants' => function($q) {
                        $q->whereNull('archived_at')->select('id', 'parent_id', 'name', 'code');
                    }, 'variants.media', 'media'])
                    ->select('id', 'name', 'code')
                    ->get();

        // Productos de la categoría "Muestras y regalos": se pueden agregar a las órdenes
        // de muestra/regalo sin necesidad de estar vinculados a ningún cliente.
        $muestra_products = Product::where('product_type', 'Muestra')
                    ->whereNull('archived_at')
                    ->with('media')
                    ->select('id', 'name', 'code')
                    ->get();

        return Inertia::render('Sale/Create', [
            'branches' => $branches,
            'quotes' => $quotes,
            'catalog_products' => $catalog_products,
            'quoteToConvertId' => $quoteToConvertId,
            'sampleTrackingData' => $sampleTrackingData,
            'muestra_products' => $muestra_products,
        ]);
    }

    /**
     * Prepara la información de un seguimiento de muestra para prellenar la Orden de
     * Venta de Muestra/Regalo (cliente, contacto, productos y notas).
     *
     * Los artículos 'nuevos' (NewProductProposal) se envían con su id de propuesta; si ya
     * fueron registrados en el catálogo (proposal->product_id) se envían como producto normal.
     */
    private function getSampleTrackingDataForSale($sampleTrackingId): ?array
    {
        if (!$sampleTrackingId) {
            return null;
        }

        $sampleTracking = SampleTracking::with(['items.itemable.media'])->whereKey($sampleTrackingId)->first();

        if (!$sampleTracking) {
            return null;
        }

        return [
            'id' => $sampleTracking->id,
            'name' => $sampleTracking->name,
            'branch_id' => $sampleTracking->branch_id,
            'contact_id' => $sampleTracking->contact_id,
            'will_be_returned' => (bool) $sampleTracking->will_be_returned,
            'sale_id' => $sampleTracking->sale_id,
            'items' => $sampleTracking->items->map(function ($item) {
                $isProposal = $item->itemable_type === NewProductProposal::class;

                return [
                    'type' => $isProposal ? 'new' : 'catalog',
                    'product_id' => $isProposal ? $item->itemable?->product_id : $item->itemable_id,
                    'new_product_proposal_id' => $isProposal ? $item->itemable_id : null,
                    'name' => $item->itemable?->name ?? 'Producto',
                    'quantity' => $item->quantity,
                    'notes' => $item->notes,
                    'image_url' => $item->itemable && method_exists($item->itemable, 'getFirstMediaUrl')
                        ? $item->itemable->getFirstMediaUrl('images')
                        : null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * La opción y el costo de flete de una OV creada desde una cotización no son editables:
     * siempre se heredan de la cotización (mismo criterio que el costo de herramental).
     */
    private function applyQuoteFreight(array $validated, bool $isVentaType): array
    {
        if (!$isVentaType || empty($validated['quote_id'])) {
            return $validated;
        }

        $quote = Quote::find($validated['quote_id']);

        if (!$quote) {
            return $validated;
        }

        $validated['freight_option'] = $quote->freight_option ?: ($validated['freight_option'] ?? null);
        $validated['freight_cost'] = $quote->freight_cost ?? 0;

        return $validated;
    }

    /**
     * Solo el Super Administrador (Dirección) puede capturar o modificar los precios
     * de los productos de una OV. Para el resto de los usuarios el precio se toma de
     * la cotización de origen y, si el producto no está en ella (o la orden no tiene
     * cotización), del precio vigente del cliente (o del precio base como respaldo).
     *
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<int, float|string>  $existingPrices  Precios ya guardados en la OV (solo edición).
     * @return array<int, array<string, mixed>>
     */
    private function applyLockedProductPrices(array $products, ?int $branchId, ?int $quoteId, array $existingPrices = []): array
    {
        $quotePrices = [];
        if ($quoteId) {
            $quotePrices = QuoteProduct::where('quote_id', $quoteId)
                ->whereNotNull('product_id')
                ->pluck('unit_price', 'product_id')
                ->map(fn ($price) => (float) $price)
                ->all();
        }

        $clientPrices = [];
        $basePrices = [];
        if ($branchId) {
            $branch = Branch::with('parent')->find($branchId);
            $productIds = collect($products)->pluck('id')->all();

            if ($branch) {
                $sourceBranch = $this->branchGroups->getProductTargetBranch($branch);
                $relatedBranchIds = $this->branchGroups->getRelatedBranchIds($branch);

                // Mismo criterio que fetchBranchProducts: se prefiere el historial de la
                // sucursal destino (matriz/líder del grupo) y se usa la fila más reciente.
                $allHistory = BranchPriceHistory::whereIn('branch_id', $relatedBranchIds)
                    ->whereIn('product_id', $productIds)
                    ->orderByDesc('valid_from')
                    ->get()
                    ->groupBy('product_id');

                foreach ($allHistory as $productId => $rows) {
                    $leaderRows = $rows->where('branch_id', $sourceBranch->id);

                    if ($leaderRows->isNotEmpty()) {
                        $latest = $leaderRows->first();
                    } else {
                        $firstBranchId = $rows->first()->branch_id;
                        $latest = $rows->where('branch_id', $firstBranchId)->first();
                    }

                    // Un precio cerrado (valid_to) equivale a no tener precio especial.
                    if ($latest && !$latest->valid_to) {
                        $clientPrices[$productId] = (float) $latest->price;
                    }
                }
            }

            $basePrices = Product::whereIn('id', $productIds)
                ->pluck('base_price', 'id')
                ->map(fn ($price) => (float) $price)
                ->all();
        }

        foreach ($products as &$product) {
            $productId = $product['id'];

            if (isset($existingPrices[$productId])) {
                $product['price'] = (float) $existingPrices[$productId];
            } elseif (isset($quotePrices[$productId])) {
                $product['price'] = $quotePrices[$productId];
            } elseif (isset($clientPrices[$productId])) {
                $product['price'] = $clientPrices[$productId];
            } elseif (isset($basePrices[$productId])) {
                $product['price'] = $basePrices[$productId];
            }
        }
        unset($product);

        return $products;
    }

    public function store(Request $request)
    {
        // --- 1. DETERMINAR TIPO Y REGLAS BASE ---
        // 'muestra' = Orden de Venta para muestras que no serán devueltas o productos
        // regalados. Comparte las reglas de 'venta' (cliente, contacto, logística y
        // envíos), pero el precio es opcional y NO mueve inventario ni genera producción:
        // se crea únicamente para poder facturarse.
        $type = $request->input('type');
        $isVentaType = $type === 'venta';
        $isMuestraType = $type === 'muestra';
        $isSaleType = $isVentaType || $isMuestraType;

        if (
            $request->hasFile('oce_media')
            && in_array($request->input('oce_status'), ['EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'], true)
        ) {
            $request->merge(['oce_status' => 'OC CARGADO']);
        }

        $rules = [
            'type' => ['required', Rule::in(['venta', 'stock', 'muestra'])],
            'oce_name' => 'nullable|string|max:255|unique:sales,oce_name',
            'oce_status' => ['nullable', Rule::in(['NO MANEJA OC', 'EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'])],
            'notes' => 'nullable|string',
            'invoice_footer' => 'nullable|string',
            'invoice_observations' => 'nullable|string',
            'currency' => 'nullable|string',
            'is_high_priority' => 'required|boolean',
            'has_low_price' => 'boolean', // NUEVO CAMPO
            'low_price_reason' => 'nullable|string', // NUEVO CAMPO AGREGADO A LA RAIZ
            'tooling_cost' => 'nullable|string',
            'products' => 'required|array|min:1',
            'products.*.id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
            'products.*.notes' => 'nullable|string',
            'products.*.customization_details' => 'nullable|array',
            'products.*.has_low_price' => 'boolean', // AGREGADO
            'products.*.low_price_reason' => 'nullable|string', // AGREGADO
            'oce_media' => 'nullable|array|max:3',
            'oce_media.*' => 'file|mimes:jpg,jpeg,png,pdf,doc,docx,xml,txt,webp|max:10000',
            'oce_request_evidence' => 'nullable|array|max:3',
            'oce_request_evidence.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
        ];

        // --- 2. AÑADIR REGLAS CONDICIONALES PARA 'VENTA' ---
        if ($isSaleType) {
            $rules['branch_id'] = ['required', 'exists:branches,id'];
            $rules['contact_id'] = ['required', 'exists:contacts,id'];
            $rules['quote_id'] = ['nullable', 'exists:quotes,id'];
            $rules['order_via'] = ['nullable', 'string', 'max:255'];
            $rules['freight_option'] = ['required', 'string', 'max:255'];
            $rules['freight_cost'] = ['nullable', 'numeric', 'min:0'];
            $rules['shipping_option'] = ['required', 'string'];
            
            // En 'venta' el precio es obligatorio; en 'muestra' es opcional (la empresa puede absorber el costo).
            $rules['products.*.price'] = $isVentaType ? ['required', 'numeric', 'min:0'] : ['nullable', 'numeric', 'min:0'];

            if ($isMuestraType) {
                $rules['sample_tracking_id'] = ['nullable', 'exists:sample_trackings,id'];
            }

            // El estatus de OCE solo aplica cuando aún no se tiene el archivo de la OC:
            // al subirlo, el estatus deja de mostrarse y no es obligatorio.
            $hasOceFile = $request->hasFile('oce_media');

            $oceStatuses = ['NO MANEJA OC', 'EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'];
            if ($hasOceFile) {
                $oceStatuses[] = 'OC CARGADO';
            }

            $rules['oce_status'] = $isVentaType && ! $hasOceFile
                ? ['required', Rule::in($oceStatuses)]
                : ['nullable', Rule::in($oceStatuses)];

            if ($isVentaType && Setting::getBool(Setting::REQUIRE_OCE_REQUEST_EVIDENCE, true)) {
                $rules['oce_request_evidence'] = [
                    Rule::requiredIf(fn () => $request->input('oce_status') === 'EN ESPERA DE OC'),
                    'array',
                    'max:3',
                ];
            }

            $rules['shipments'] = ['required', 'array', 'min:1'];
            $rules['shipments.*.promise_date'] = ['required', 'date'];
            $rules['shipments.*.shipping_company'] = ['nullable', 'string', 'max:255'];
            $rules['shipments.*.tracking_guide'] = ['nullable', 'string', 'max:255'];
            $rules['shipments.*.acknowledgement_file'] = ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,doc,docx,xml,txt,webp|max:10000'];
            $rules['shipments.*.products'] = ['required', 'array'];
            $rules['shipments.*.products.*.product_id'] = ['required', 'exists:products,id'];
            $rules['shipments.*.products.*.quantity'] = ['required', 'integer', 'min:0'];
        } else {
            // Regla para 'stock': el precio no es requerido, pero si se envía debe ser numérico.
            $rules['products.*.price'] = ['nullable', 'numeric', 'min:0'];
        }

        $validated = $request->validate($rules);

        // --- LOGÍSTICA DE FLETE HEREDADA DE LA COTIZACIÓN ---
        $validated = $this->applyQuoteFreight($validated, $isVentaType);

        // --- OBTENER LA FECHA PROMESA DEL PRIMER ENVÍO ---
        $firstPromiseDate = ($isSaleType && !empty($validated['shipments'])) ? ($validated['shipments'][0]['promise_date'] ?? null) : null;

        // --- PRECIOS: SOLO SUPER ADMINISTRADOR PUEDE CAPTURARLOS/MODIFICARLOS ---
        if ($isVentaType && !Auth::user()->hasRole('Super Administrador')) {
            $validated['products'] = $this->applyLockedProductPrices(
                $validated['products'],
                $validated['branch_id'] ?? null,
                $validated['quote_id'] ?? null
            );
        }

        // --- VALIDAR QUE EL SEGUIMIENTO DE MUESTRA NO TENGA YA UNA ORDEN VINCULADA ---
        // Cada seguimiento de muestra solo puede generar UNA Orden de Venta. Además, la OV de
        // muestra/regalo hereda el estatus del seguimiento del que proviene.
        $sampleTrackingForSale = null;
        if ($isMuestraType && !empty($validated['sample_tracking_id'])) {
            $sampleTrackingForSale = SampleTracking::whereKey($validated['sample_tracking_id'])->first();

            if ($sampleTrackingForSale?->sale_id) {
                throw ValidationException::withMessages([
                    'sample_tracking_id' => 'Este seguimiento de muestra ya tiene una Orden de Venta vinculada; no se puede crear otra.',
                ]);
            }

            if ($sampleTrackingForSale && !$sampleTrackingForSale->authorized_at) {
                throw ValidationException::withMessages([
                    'sample_tracking_id' => 'El seguimiento de muestra debe estar autorizado antes de crear su Orden de Venta.',
                ]);
            }
        }

        DB::beginTransaction();

        try {
            // --- 3. CREAR LA ORDEN (VENTA O STOCK) ---
            $sale = Sale::create([
                'type' => $validated['type'],
                'user_id' => auth()->id(),
                'status' => $isMuestraType ? ($sampleTrackingForSale?->status ?? 'Pendiente') : 'Pendiente', // En muestra/regalo hereda el estatus del seguimiento
                // En 'muestra' no aplican precios bajos ni costo de herramental.
                'has_low_price' => $isMuestraType ? false : ($validated['has_low_price'] ?? false),
                'oce_name' => $validated['oce_name'] ?? null,
                'oce_status' => $isMuestraType ? null : (($validated['oce_status'] ?? null) ?: null),
                'notes' => $validated['notes'] ?? null,
                'invoice_footer' => $validated['invoice_footer'] ?? null,
                'invoice_observations' => $validated['invoice_observations'] ?? null,
                'currency' => $validated['currency'] ?? null,
                'is_high_priority' => $validated['is_high_priority'],
                'tooling_cost' => $isMuestraType ? null : ($validated['tooling_cost'] ?? null),
                'promise_date' => $firstPromiseDate, // Se asigna la fecha del primer envío
                
                // Campos que son nulos para 'stock'
                'branch_id' => $validated['branch_id'] ?? null,
                'contact_id' => $validated['contact_id'] ?? null,
                'quote_id' => $isMuestraType ? null : ($validated['quote_id'] ?? null),
                'order_via' => $validated['order_via'] ?? null,
                'freight_option' => $validated['freight_option'] ?? null,
                'freight_cost' => $validated['freight_cost'] ?? 0,
                'shipping_option' => $validated['shipping_option'] ?? null,
                
                'total_amount' => $isSaleType ? array_reduce($validated['products'], function ($carry, $product) {
                    return $carry + ($product['quantity'] * ($product['price'] ?? 0));
                }, 0) : 0,
            ]);
            
            if ($isVentaType && !empty($validated['quote_id'])) {
                Quote::find($validated['quote_id'])->update([
                    'sale_id' => $sale->id,
                    'status' => 'Aceptada'
                ]);
            }

            // --- VINCULAR EL SEGUIMIENTO DE MUESTRA CON LA ORDEN (solo muestra/regalo) ---
            if ($isMuestraType && !empty($validated['sample_tracking_id'])) {
                SampleTracking::where('id', $validated['sample_tracking_id'])->update(['sale_id' => $sale->id]);
            }

            // --- 4. GUARDAR PRODUCTOS DE LA ORDEN ---
            $saleProductsMap = [];
            foreach ($validated['products'] as $productData) {
                $saleProduct = $sale->saleProducts()->create([
                    'product_id' => $productData['id'],
                    'quantity' => $productData['quantity'],
                    'price' => $productData['price'] ?? 0,
                    'notes' => $productData['notes'] ?? null,
                    'customization_details' => $productData['customization_details'] ?? null,
                    'has_low_price' => $isMuestraType ? false : ($productData['has_low_price'] ?? false), // AGREGADO
                    'low_price_reason' => $isMuestraType ? null : ($productData['low_price_reason'] ?? null), // AGREGADO
                    'quantity_produced' => 0,
                    'quantity_shipped' => 0,
                    // En 'muestra' no hay nada que producir: la orden es solo para facturar.
                    'quantity_to_produce' => $isMuestraType ? 0 : $productData['quantity'],
                ]);
                $saleProductsMap[$productData['id']] = $saleProduct->id;
            }

            // --- 5. NUEVO: CREAR ENVÍOS Y SUS PRODUCTOS (SOLO PARA VENTAS) ---
            if ($isSaleType && !empty($validated['shipments'])) {
                foreach ($validated['shipments'] as $shipmentData) {
                    // Crear el envío asociado a la venta
                    $shipment = $sale->shipments()->create([
                        'status' => 'Pendiente',
                        'promise_date' => $shipmentData['promise_date'] ?? null,
                        'shipping_company' => $shipmentData['shipping_company'] ?? null,
                        'tracking_guide' => $shipmentData['tracking_guide'] ?? null,
                    ]);

                    // Asociar productos al envío
                    if (!empty($shipmentData['products'])) {
                        foreach ($shipmentData['products'] as $productShipmentData) {
                            // Usar el mapa para encontrar el ID del producto de la venta correspondiente
                            $saleProductId = $saleProductsMap[$productShipmentData['product_id']] ?? null;

                            if ($saleProductId && $productShipmentData['quantity'] > 0) {
                                $shipment->shipmentProducts()->create([
                                    'sale_product_id' => $saleProductId,
                                    'quantity' => $productShipmentData['quantity'],
                                ]);
                            }
                        }
                    }
                }
            }
            // --- 6. LÓGICA DE INVENTARIO Y PRODUCCIÓN (PARA VENTAS Y STOCK) ---
            // NOTA: las órdenes de muestra/regalo NO mueven inventario ni generan
            // producción; se crean únicamente para poder facturar la muestra/regalo.
            // SaleStockService además guarda los faltantes (adeudos) de producto terminado
            // y de componentes para rebajarlos cuando se registre su entrada al almacén.
            if (!$isMuestraType) {
                $this->saleStock->apply($sale);
            }

            // --- 6b. DESCUENTO DE STOCK DE PRODUCTOS DE "MUESTRAS Y REGALOS" ---
            // Las piezas de muestra/regalo se descuentan al crear la orden para que queden
            // comprometidas y no se puedan tomar en otra orden (no generan producción).
            if ($isMuestraType) {
                $this->applyMuestraStockForSale($sale);
            }
            
            // --- 7. MANEJAR ARCHIVOS ADJUNTOS ---
            if ($request->hasFile('oce_media')) {
                $sale->addMultipleMediaFromRequest(['oce_media'])->each(function ($fileAdder) {
                    $fileAdder->withCustomProperties($this->uploaderProperties())
                        ->toMediaCollection('oce_media');
                });
            }

            if ($request->hasFile('oce_request_evidence')) {
                $sale->addMultipleMediaFromRequest(['oce_request_evidence'])->each(function ($fileAdder) {
                    $fileAdder->withCustomProperties($this->uploaderProperties())
                        ->toMediaCollection('oce_request_evidence');
                });
            }

            DB::commit();

            // --------------------------------------------------------------------------
            // ---> NUEVO: DESPACHAR EL JOB PARA VERIFICAR STOCK Y NOTIFICAR
            // Se ejecuta después del commit para asegurar que los descuentos 
            // de inventario ya están aplicados en la base de datos.
            // NOTA: en órdenes de muestra/regalo no hay movimientos de inventario, no aplica.
            // --------------------------------------------------------------------------
            if (!$isMuestraType) {
                CheckLowStockAndNotifyJob::dispatch($sale);
            }
            // <--- FIN NUEVO

            Log::info("Órden #{$sale->id} (tipo: {$sale->type}) creada por el usuario " . auth()->id());

            return redirect()->route('sales.show', $sale->id);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al crear la órden: " . $e->getMessage());
            Log::error($e->getTraceAsString());
            return back()->withInput()->withErrors(['generic_error' => 'Ocurrió un error inesperado. Por favor, contacta a soporte.']);
        }
    }

    public function show(Sale $sale)
    {
        // Sucursal desde donde se leen los precios (matriz o líder del grupo).
        $sale->loadMissing('branch');
        $priceSourceBranch = $this->branchGroups->getProductTargetBranch($sale->branch);

        $sale->load([
            'branch:id,name,rfc,business_name,address,post_code,status,parent_branch_id',
            'branch.parent:id,name,rfc,business_name',
            'media',
            'invoiceDocuments.versions',
            'cancellationRequests.media',
            'user:id,name',
            'productions.tasks', 
            'saleProducts.product.media',
            'saleProducts.product.parent.media',
            
            'saleProducts.product.priceHistory' => function ($q) {
                $q->with('user')->orderBy('created_at', 'desc'); 
            },

            // Precios especiales por volumen del cliente (de la matriz o líder del grupo).
            'saleProducts.product.volumePrices' => function ($q) use ($priceSourceBranch) {
                $q->where('branch_id', $priceSourceBranch->id)
                  ->with('user:id,name')
                  ->orderBy('min_quantity');
            },
            
            // --- AQUÍ ESTÁN LOS CAMBIOS PARA EL STOCK COMPUESTO ---
            'saleProducts.product.storages', // Almacenes del producto simple
            'saleProducts.product.components.storages', // Almacenes de los componentes (si es padre compuesto)
            'saleProducts.product.parent.components.storages', // Almacenes de los componentes (si es hijo/variante)
            // -----------------------------------------------------

            'shipments.media',
            'contact:id,name,prefix',
            'contact.details',
            'productExchanges.returnedProduct',
            'productExchanges.newProduct',
            'productExchanges.user',
            'productExchanges.media',
        ]);

        $storages = \App\Models\Storage::select('id', 'location')->get();
        
        $products = [];
        
        if ($sale->branch_id) {
            $branch = \App\Models\Branch::find($sale->branch_id);
            
            $productSourceBranch = $branch->parent_branch_id 
                ? \App\Models\Branch::find($branch->parent_branch_id) 
                : $branch;

            $products = $productSourceBranch->products()
                ->where('is_sellable', true)
                ->select('products.id', 'products.name', 'products.code')
                ->get();
        }

        return Inertia::render('Sale/Show', [
            'sale' => $sale,
            'storages' => $storages,
            'products' => $products,
            'suggestedShippingRates' => (new ShippingRateSuggestionService())->forSale($sale),
            'linkedSampleTracking' => SampleTracking::where('sale_id', $sale->id)->select('id', 'name', 'status', 'will_be_returned')->first(),
            // Aviso cuando la cotización de origen ya tiene una versión más reciente.
            'quoteUpdate' => $this->quoteUpdates->status($sale),
        ]);
    }

    /**
     * Actualiza la Orden de Venta con la última versión de su cotización.
     *
     * Solo se sincronizan productos/cantidades, herramental, flete y notas. La
     * autorización de la orden se conserva tal cual (nombre y fecha originales).
     */
    public function syncQuote(Request $request, Sale $sale)
    {
        $user = $request->user();

        $canEdit = $user->hasAnyPermission(['Editar ordenes de venta', 'Crear ordenes de venta'])
            || (int) $sale->user_id === (int) $user->id;

        abort_unless($canEdit, 403, 'No tienes permiso para actualizar esta orden de venta.');

        $validated = $request->validate([
            'link_new_products' => 'nullable|boolean',
            'custom_brands' => 'nullable|array',
            'custom_brands.*' => 'nullable|exists:brands,id',
        ]);

        // Si la autorización se retiró solo para editar, al sincronizar se vuelve a
        // autorizar automáticamente (mismo comportamiento que al guardar la edición).
        $reauthAfterSync = (bool) $sale->authorization_withdrawn_for_edit;

        $summary = $this->quoteUpdates->sync(
            $sale,
            $user,
            (bool) ($validated['link_new_products'] ?? false),
            $validated['custom_brands'] ?? []
        );

        if ($reauthAfterSync) {
            $this->reauthorizeAfterEdit($sale->fresh());
        }

        $message = 'Orden actualizada con la cotización más reciente';

        if ($summary['added_products'] > 0) {
            $message .= ": {$summary['added_products']} producto(s) agregado(s)";
        }
        if ($summary['updated_products'] > 0) {
            $message .= ", {$summary['updated_products']} actualizado(s)";
        }
        if ($summary['removed_products'] > 0) {
            $message .= ", {$summary['removed_products']} retirado(s)";
        }
        if ($summary['linked_products'] > 0) {
            $message .= ". {$summary['linked_products']} producto(s) vinculado(s) al cliente";
        }

        if ($reauthAfterSync) {
            $message .= '. La orden se autorizó de nuevo';
        }

        Log::info("Órden #{$sale->id} sincronizada con la última versión de su cotización por el usuario " . $user->id);

        return back()->with('success', $message . '.');
    }

    /**
     * Historial de acciones de la orden (producción, facturación, envíos, archivos).
     */
    public function timeline(Sale $sale, SaleTimelineService $timeline)
    {
        return response()->json([
            'events' => $timeline->forSale($sale),
        ]);
    }

    /**
     * Sube o reemplaza un testigo de producción desde los detalles de la orden.
     */
    public function storeTestigo(Request $request, Sale $sale, SaleTestigoService $testigos)
    {
        abort_unless(
            $this->canManageSaleTestigos($sale, $request->user()),
            403,
            'No tienes permiso para subir testigos de esta orden.'
        );

        $validated = $request->validate([
            'testigo_type' => ['required', Rule::in(array_keys(SaleTestigoService::COLLECTIONS))],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $testigos->store($sale, $validated['testigo_type'], $request->file('image'), $request->user());

        return back()->with('success', 'Testigo de producción guardado correctamente.');
    }

    /**
     * Elimina un testigo de producción desde los detalles de la orden.
     */
    public function destroyTestigo(Request $request, Sale $sale, int $media, SaleTestigoService $testigos)
    {
        abort_unless(
            $this->canManageSaleTestigos($sale, $request->user()),
            403,
            'No tienes permiso para eliminar testigos de esta orden.'
        );

        $testigos->destroy($sale, $media);

        return back()->with('success', 'Testigo de producción eliminado correctamente.');
    }

    /**
     * Descarga una evidencia o testigo asociado a la orden.
     */
    public function downloadMedia(Sale $sale, int $media)
    {
        $shipmentIds = $sale->shipments()->pluck('id');

        $mediaItem = Media::query()
            ->whereKey($media)
            ->where(function ($query) use ($sale, $shipmentIds) {
                $query->where(function ($q) use ($sale) {
                    $q->where('model_type', Sale::class)->where('model_id', $sale->id);
                })->orWhere(function ($q) use ($shipmentIds) {
                    $q->where('model_type', Shipment::class)->whereIn('model_id', $shipmentIds);
                });
            })
            ->firstOrFail();

        abort_unless(
            in_array($mediaItem->collection_name, self::DOWNLOADABLE_MEDIA_COLLECTIONS, true),
            404
        );

        $path = $mediaItem->getPath();

        abort_unless($path && is_file($path), 404, 'El archivo no está disponible.');

        return response()->download($path, $mediaItem->file_name);
    }

    private function canManageSaleTestigos(Sale $sale, ?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ((int) $sale->user_id === (int) $user->id) {
            return true;
        }

        if ($user->permissions->contains('name', 'Editar ordenes de venta')
            || $user->permissions->contains('name', 'Ver todas las ventas')) {
            return true;
        }

        return $user->hasAnyRole(['Jefe de producción', 'Super Administrador', 'Samuel', 'Asistente de director']);
    }

    public function edit(Sale $sale)
    {
        $branches = Branch::select('id', 'name')->with('contacts')->get();

        // Excluir familias de cotizaciones donde ALGUNA versión ya tiene OV vinculada
        $familiesWithSale = Quote::whereNotNull('sale_id')->pluck('root_quote_id')->unique()->filter();

        $quotes = Quote::where('authorized_at', '!=', null)
                    ->latest()
                    ->where('is_active', true)
                    ->where('status', 'Aceptada')
                    ->when($familiesWithSale->isNotEmpty(), function ($q) use ($familiesWithSale) {
                        $q->whereNotIn('root_quote_id', $familiesWithSale);
                    })
                    ->select('id', 'branch_id', 'sale_id')
                    ->with('branch:id,name')
                    ->take(100)
                    ->get();
        
        // MODIFICACIÓN: Igualmente en edición, cargar productos con estructura parent-variant
        $catalog_products = Product::whereNull('parent_id')
                    ->whereNull('archived_at')
                    ->with(['variants' => function($q) {
                        $q->whereNull('archived_at')->select('id', 'parent_id', 'name', 'code');
                    }, 'variants.media', 'media'])
                    ->select('id', 'name', 'code')
                    ->get();

        // Productos de la categoría "Muestras y regalos": se pueden agregar a las órdenes
        // de muestra/regalo sin necesidad de estar vinculados a ningún cliente.
        $muestra_products = Product::where('product_type', 'Muestra')
                    ->whereNull('archived_at')
                    ->with('media')
                    ->select('id', 'name', 'code')
                    ->get();

        return Inertia::render('Sale/Edit', [
            'branches' => $branches,
            'quotes' => $quotes,
            'catalog_products' => $catalog_products,
            'sale' => $sale->load(['branch.contacts', 'saleProducts.product.media', 'shipments.shipmentProducts.saleProduct.product', 'media']),
            'linkedSampleTracking' => SampleTracking::where('sale_id', $sale->id)->select('id', 'name', 'status', 'will_be_returned')->first(),
            'muestra_products' => $muestra_products,
        ]);
    }

    public function update(Request $request, Sale $sale)
    {
        // Si la autorización se retiró solo para editar, al guardar la orden se autoriza
        // de nuevo automáticamente, sin importar quién la edite (agiliza las ediciones
        // de órdenes que ya estaban autorizadas).
        $reauthAfterEdit = (bool) $sale->authorization_withdrawn_for_edit;

        // --- 1. DETERMINAR TIPO Y REGLAS BASE ---
        // 'muestra' comparte las reglas de 'venta' (cliente, contacto, logística y envíos),
        // pero el precio es opcional y NO mueve inventario ni genera producción.
        $isVentaType = $sale->type === 'venta';
        $isMuestraType = $sale->type === 'muestra';
        $isSaleType = $isVentaType || $isMuestraType;

        $hasOceFile = $request->hasFile('oce_media') || $sale->getMedia('oce_media')->isNotEmpty();
        if (
            $hasOceFile
            && in_array($request->input('oce_status'), ['EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'], true)
        ) {
            $request->merge(['oce_status' => 'OC CARGADO']);
        }

        $rules = [
            'oce_name' => 'nullable|string|max:255|unique:sales,oce_name,' . $sale->id,
            'oce_status' => ['nullable', Rule::in(['NO MANEJA OC', 'EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'])],
            'notes' => 'nullable|string',
            'invoice_footer' => 'nullable|string',
            'invoice_observations' => 'nullable|string',
            'currency' => 'nullable|string',
            'is_high_priority' => 'required|boolean',
            'has_low_price' => 'boolean',
            'low_price_reason' => 'nullable|string', // NUEVO CAMPO AGREGADO A LA RAIZ
            'tooling_cost' => 'nullable|string',
            'products' => 'required|array|min:1',
            'products.*.id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
            'products.*.notes' => 'nullable|string',
            'products.*.customization_details' => 'nullable|array',
            'products.*.has_low_price' => 'boolean', // AGREGADO
            'products.*.low_price_reason' => 'nullable|string', // AGREGADO
            'oce_media' => 'nullable|array|max:3',
            'oce_media.*' => 'file|mimes:jpg,jpeg,png,pdf,doc,docx,xml,txt,webp|max:10000',
            'oce_request_evidence' => 'nullable|array|max:3',
            'oce_request_evidence.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
        ];

        // --- 2. AÑADIR REGLAS CONDICIONALES PARA 'VENTA' ---
        if ($isSaleType) {
            $rules['branch_id'] = ['required', 'exists:branches,id'];
            $rules['contact_id'] = ['required', 'exists:contacts,id'];
            $rules['quote_id'] = ['nullable', 'exists:quotes,id'];
            $rules['order_via'] = ['nullable', 'string', 'max:255'];
            $rules['freight_option'] = ['required', 'string', 'max:255'];
            $rules['freight_cost'] = ['nullable', 'numeric', 'min:0'];
            $rules['shipping_option'] = ['required', 'string'];
            
            // En 'venta' el precio es obligatorio; en 'muestra' es opcional (la empresa puede absorber el costo).
            $rules['products.*.price'] = $isVentaType ? ['required', 'numeric', 'min:0'] : ['nullable', 'numeric', 'min:0'];

            // El estatus de OCE solo aplica cuando la orden aún no tiene archivo de OC.
            $oceStatuses = ['NO MANEJA OC', 'EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'];
            if ($hasOceFile) {
                $oceStatuses[] = 'OC CARGADO';
            }

            $rules['oce_status'] = $isVentaType && ! $hasOceFile
                ? ['required', Rule::in($oceStatuses)]
                : ['nullable', Rule::in($oceStatuses)];

            if ($isVentaType && Setting::getBool(Setting::REQUIRE_OCE_REQUEST_EVIDENCE, true)) {
                $hasExistingRequestEvidence = $sale->getMedia('oce_request_evidence')->isNotEmpty()
                    || !empty($request->file('oce_request_evidence'));

                $rules['oce_request_evidence'] = [
                    Rule::requiredIf(fn () => $request->input('oce_status') === 'EN ESPERA DE OC' && !$hasExistingRequestEvidence),
                    'array',
                    'max:3',
                ];
            }

            // Reglas para envíos
            $rules['shipments'] = ['required', 'array', 'min:1'];
            $rules['shipments.*.id'] = ['nullable', 'exists:shipments,id']; // Para identificar envíos existentes
            $rules['shipments.*.promise_date'] = ['required', 'date'];
            $rules['shipments.*.shipping_company'] = ['nullable', 'string', 'max:255'];
            $rules['shipments.*.tracking_guide'] = ['nullable', 'string', 'max:255'];
            $rules['shipments.*.acknowledgement_file'] = ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,doc,docx,xml,txt,webp|max:10000'];
            $rules['shipments.*.products'] = ['required', 'array'];
            $rules['shipments.*.products.*.product_id'] = ['required', 'exists:products,id'];
            $rules['shipments.*.products.*.quantity'] = ['required', 'integer', 'min:0'];
        } else {
            $rules['products.*.price'] = ['nullable', 'numeric', 'min:0'];
        }

        $validated = $request->validate($rules);

        // --- LOGÍSTICA DE FLETE HEREDADA DE LA COTIZACIÓN ---
        $validated = $this->applyQuoteFreight($validated, $isVentaType);

        // --- OBTENER LA FECHA PROMESA DEL PRIMER ENVÍO ---
        $firstPromiseDate = ($isSaleType && !empty($validated['shipments'])) ? ($validated['shipments'][0]['promise_date'] ?? null) : null;

        // --- PRECIOS: SOLO SUPER ADMINISTRADOR PUEDE MODIFICARLOS ---
        // El resto de usuarios conserva los precios ya guardados en la OV y, para
        // productos nuevos, se toman de la cotización o del precio vigente del cliente.
        if ($isVentaType && !Auth::user()->hasRole('Super Administrador')) {
            $validated['products'] = $this->applyLockedProductPrices(
                $validated['products'],
                $validated['branch_id'] ?? $sale->branch_id,
                $validated['quote_id'] ?? $sale->quote_id,
                $sale->saleProducts()->pluck('price', 'product_id')->all()
            );
        }

        DB::beginTransaction();

        try {

            // --- 3. REVERTIR MOVIMIENTOS DE STOCK ANTERIORES (SOLO VENTAS) ---
            if ($isVentaType) {
                $this->saleStock->revert($sale);
            }

            // --- 3b. REVERTIR EL DESCUENTO DE PIEZAS DE "MUESTRAS Y REGALOS" ---
            if ($isMuestraType) {
                $this->revertMuestraStockForSale($sale);
            }

            // --- 4. ACTUALIZAR LA ORDEN ---
            $updateData = [
                'oce_name' => $validated['oce_name'] ?? null,
                'oce_status' => ($validated['oce_status'] ?? null) ?: null,
                'notes' => $validated['notes'] ?? null,
                'invoice_footer' => $validated['invoice_footer'] ?? null,
                'invoice_observations' => $validated['invoice_observations'] ?? null,
                'currency' => $validated['currency'] ?? null,
                'is_high_priority' => $validated['is_high_priority'],
                // En 'muestra' no aplican precios bajos ni costo de herramental.
                'has_low_price' => $isMuestraType ? false : ($validated['has_low_price'] ?? false),
                'tooling_cost' => $isMuestraType ? null : ($validated['tooling_cost'] ?? null),
                'promise_date' => $firstPromiseDate,
                'branch_id' => $validated['branch_id'] ?? null,
                'contact_id' => $validated['contact_id'] ?? null,
                'quote_id' => $isMuestraType ? null : ($validated['quote_id'] ?? null),
                'order_via' => $validated['order_via'] ?? null,
                'freight_option' => $validated['freight_option'] ?? null,
                'freight_cost' => $validated['freight_cost'] ?? 0,
                'shipping_option' => $validated['shipping_option'] ?? null,
                'total_amount' => $isSaleType ? array_reduce($validated['products'], function ($carry, $product) {
                    return $carry + ($product['quantity'] * ($product['price'] ?? 0));
                }, 0) : 0,
            ];

            // Validar si debemos resetear el estatus a "Pendiente". Se conserva
            // 'authorized_user_name' para que siempre se sepa quién autorizó la orden.
            if (in_array($sale->status, ['Pendiente', 'Autorizada'])) {
                $updateData['status'] = 'Pendiente';
                $updateData['authorized_at'] = null;
            }

            $sale->update($updateData);

            // --- 5. SINCRONIZAR PRODUCTOS DE LA ORDEN ---
            $productIdsFromRequest = collect($validated['products'])->pluck('id');
            $sale->saleProducts()->whereNotIn('product_id', $productIdsFromRequest)->delete();

            foreach ($validated['products'] as $productData) {
                $sale->saleProducts()->updateOrCreate(
                    ['product_id' => $productData['id']],
                    [
                        'quantity' => $productData['quantity'],
                        'price' => $productData['price'] ?? 0,
                        'notes' => $productData['notes'] ?? null,
                        'customization_details' => $productData['customization_details'] ?? null,
                        'has_low_price' => $isMuestraType ? false : ($productData['has_low_price'] ?? false), // AGREGADO
                        'low_price_reason' => $isMuestraType ? null : ($productData['low_price_reason'] ?? null), // AGREGADO
                    ]
                );
            }
            
            // --- 6. SINCRONIZAR ENVÍOS Y SUS PRODUCTOS (SOLO PARA VENTAS) ---
            if ($isSaleType) {
                // Forzamos la recarga de la relación para asegurar que tenemos los datos más frescos
                $sale->load('saleProducts');
                // Creamos un mapa para encontrar fácilmente el 'sale_product_id' a partir del 'product_id'
                $saleProductsMap = $sale->saleProducts()->pluck('id', 'product_id');

                $incomingShipmentIds = collect($validated['shipments'])->pluck('id')->filter();
                
                // Eliminar envíos que ya no están en la petición
                $sale->shipments()->whereNotIn('id', $incomingShipmentIds)->delete();

                foreach ($validated['shipments'] as $shipmentData) {
                    // Actualizar o crear el envío
                    $shipment = $sale->shipments()->updateOrCreate(
                        ['id' => $shipmentData['id'] ?? null],
                        [
                            'status' => $shipmentData['status'] ?? 'Pendiente',
                            'promise_date' => $shipmentData['promise_date'] ?? null,
                            'shipping_company' => $shipmentData['shipping_company'] ?? null,
                            'tracking_guide' => $shipmentData['tracking_guide'] ?? null,
                        ]
                    );

                    // Sincronizar los productos de este envío (MANUALMENTE para relaciones HasMany)
                    $saleProductIdsInRequest = [];
                    $productSyncData = [];

                    // 1. Preparar los datos y los IDs de la petición actual
                    foreach($shipmentData['products'] as $productShipmentData) {
                        $saleProductId = $saleProductsMap->get($productShipmentData['product_id']);
                        // Solo procesar si el producto existe en la orden y la cantidad es positiva
                        if ($saleProductId && $productShipmentData['quantity'] > 0) {
                            $saleProductIdsInRequest[] = $saleProductId;
                            $productSyncData[$saleProductId] = ['quantity' => $productShipmentData['quantity']];
                        }
                    }

                    // 2. Eliminar los productos que se quitaron de este envío
                    $shipment->shipmentProducts()->whereNotIn('sale_product_id', $saleProductIdsInRequest)->delete();

                    // 3. Actualizar o crear los productos que están en el envío
                    foreach ($productSyncData as $saleProdId => $data) {
                        $shipment->shipmentProducts()->updateOrCreate(
                            ['sale_product_id' => $saleProdId],  // Condición para buscar
                            ['quantity' => $data['quantity']]   // Datos para actualizar o crear
                        );
                    }
                }
            }

            // --- 6b. RE-APLICAR EL DESCUENTO DE PIEZAS DE "MUESTRAS Y REGALOS" ---
            if ($isMuestraType) {
                $this->applyMuestraStockForSale($sale);
            }

            $sale->unsetRelation('productions');
            $sale->unsetRelation('saleProducts');
            $sale->registerShippingEntries();

            // --- 7. RE-APLICAR LÓGICA DE INVENTARIO (COMO EN EL STORE) ---
            // Las órdenes de muestra/regalo no mueven inventario ni generan producción.
            // El servicio vuelve a calcular los faltantes (adeudos) de la orden.
            if ($isVentaType) {
                $this->saleStock->apply($sale);
            }
            
            // --- 8. MANEJAR ARCHIVOS ADJUNTOS ---
            if ($request->hasFile('oce_media')) {
                $sale->addMultipleMediaFromRequest(['oce_media'])->each(function ($fileAdder) {
                    $fileAdder->withCustomProperties($this->uploaderProperties())
                        ->toMediaCollection('oce_media');
                });
            }

            if ($request->hasFile('oce_request_evidence')) {
                $sale->addMultipleMediaFromRequest(['oce_request_evidence'])->each(function ($fileAdder) {
                    $fileAdder->withCustomProperties($this->uploaderProperties())
                        ->toMediaCollection('oce_request_evidence');
                });
            }

            // --- 9. REAUTORIZAR SI LA AUTORIZACIÓN SE RETIRÓ PARA EDITAR ---
            if ($reauthAfterEdit) {
                $this->reauthorizeAfterEdit($sale);
            }
            
            DB::commit();

            // --------------------------------------------------------------------------
            // ---> NUEVO: DESPACHAR EL JOB PARA VERIFICAR STOCK Y NOTIFICAR
            // Se vuelve a ejecutar en update porque los movimientos pudieron alterar el stock
            // NOTA: en órdenes de muestra/regalo no hay movimientos de inventario, no aplica.
            // --------------------------------------------------------------------------
            if (!$isMuestraType) {
                CheckLowStockAndNotifyJob::dispatch($sale);
            }
            // <--- FIN NUEVO

            Log::info("Órden #{$sale->id} (tipo: {$sale->type}) actualizada por el usuario " . auth()->id());
            return redirect()->route('sales.show', $sale->id);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al actualizar la órden #{$sale->id}: " . $e->getMessage());
            Log::error($e->getTraceAsString());
            return back()->withInput()->withErrors(['generic_error' => 'Ocurrió un error inesperado al actualizar la orden.']);
        }
    }

    /**
     * Adjunta archivos de OCE (Orden de Compra de Exterior) desde el detalle de la venta.
     * Los archivos se eliminan con la ruta general `media.delete-file`.
     */
    public function uploadOceMedia(Request $request, Sale $sale)
    {
        $user = Auth::user();

        $canUpload = $user->hasAnyPermission(['Editar ordenes de venta', 'Crear ordenes de venta'])
            || (int) $sale->user_id === (int) $user->id;

        abort_unless($canUpload, 403);

        $request->validate([
            'oce_name' => ['nullable', 'string', 'max:255', 'unique:sales,oce_name,' . $sale->id],
            'oce_media' => ['required', 'array', 'max:3'],
            'oce_media.*' => ['file', 'mimes:jpg,jpeg,png,pdf,doc,docx,xml,txt,webp', 'max:10000'],
        ]);

        $currentCount = $sale->getMedia('oce_media')->count();
        $incoming = count($request->file('oce_media') ?? []);

        if ($currentCount + $incoming > 3) {
            return back()->withErrors([
                'oce_media' => 'Máximo 3 archivos de OCE por orden. Elimina alguno antes de subir otro.',
            ]);
        }

        $sale->addMultipleMediaFromRequest(['oce_media'])->each(function ($fileAdder) {
            $fileAdder->withCustomProperties($this->uploaderProperties())
                ->toMediaCollection('oce_media');
        });

        $saleUpdates = [];

        if ($request->filled('oce_name')) {
            $saleUpdates['oce_name'] = $request->oce_name;
        }

        if (in_array($sale->oce_status, ['EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'], true)) {
            $saleUpdates['oce_status'] = 'OC CARGADO';
        }

        if ($saleUpdates) {
            $sale->update($saleUpdates);
        }

        Log::info("Archivos de OCE adjuntados a la órden #{$sale->id} por el usuario " . auth()->id());

        return back()->with('success', 'Archivo(s) de OCE adjuntados correctamente.');
    }

    /**
     * Adjunta uno o varios PDF / XML de factura o de pre-factura a la orden.
     * Solo el personal con el permiso "Crear facturas" puede subirlos.
     */
    public function uploadInvoiceMedia(Request $request, Sale $sale)
    {
        $user = Auth::user();

        abort_unless($user->hasPermissionTo('Crear facturas'), 403, 'Solo el personal encargado de facturas puede subir estos archivos.');

        $invoiceKind = $request->input('invoice_kind') === 'pre_invoice' ? 'pre_invoice' : 'invoice';
        $isPreInvoice = $invoiceKind === 'pre_invoice';

        // Cada archivo se vincula al folio (documento) seleccionado por el usuario.
        $document = null;
        if ($request->filled('document_id')) {
            $document = $sale->invoiceDocuments()
                ->whereKey($request->input('document_id'))
                ->where('type', $invoiceKind)
                ->first();

            abort_unless($document, 422, 'El folio seleccionado no pertenece a esta orden.');
        }

        $uploader = $this->uploaderProperties();

        $customProperties = array_merge(
            $document ? ['folio' => $document->folio, 'document_type' => $invoiceKind] : [],
            $uploader
        );

        // Se normalizan los archivos a arreglos para aceptar tanto una selección
        // múltiple como la subida de un solo archivo.
        $toFilesArray = fn ($files) => is_array($files) ? array_values(array_filter($files)) : ($files ? [$files] : []);

        $pdfFiles = $toFilesArray($request->file($isPreInvoice ? 'pre_invoice_pdf' : 'invoice_pdf'));
        // La pre-factura solo se maneja en PDF; el XML es exclusivo del timbrado.
        $xmlFiles = $isPreInvoice ? [] : $toFilesArray($request->file('invoice_xml'));

        $collections = $isPreInvoice
            ? ['pre_invoice_pdf' => $pdfFiles]
            : ['invoice_pdf' => $pdfFiles, 'invoice_xml' => $xmlFiles];

        $prefix = $isPreInvoice ? 'pre_invoice_' : 'invoice_';

        $rules = [
            $prefix . 'pdf' => ['array'],
            $prefix . 'pdf.*' => ['file', 'mimes:pdf', 'max:10240'],
        ];

        if (! $isPreInvoice) {
            $rules[$prefix . 'xml'] = ['array'];
            $rules[$prefix . 'xml.*'] = ['file', 'mimes:xml,txt', 'max:10240'];
        }

        Validator::make([$prefix . 'pdf' => $pdfFiles, $prefix . 'xml' => $xmlFiles], $rules)->validate();

        if ($isPreInvoice && ! empty($toFilesArray($request->file('pre_invoice_xml')))) {
            return back()->withErrors([
                'invoice_files' => 'La pre-factura no lleva XML; el XML solo se adjunta en la factura timbrada.',
            ]);
        }

        if (empty($pdfFiles) && empty($xmlFiles)) {
            return back()->withErrors([
                'invoice_files' => $isPreInvoice
                    ? 'Selecciona el archivo PDF de la pre-factura.'
                    : 'Selecciona al menos un archivo (PDF o XML).',
            ]);
        }

        // La carga de varios archivos por folio se puede deshabilitar desde Configuraciones.
        if (!Setting::getBool(Setting::ALLOW_MULTIPLE_INVOICE_FILES, true)) {
            $documentFolio = $document?->folio;

            foreach ($collections as $collection => $files) {
                if (count($files) > 1) {
                    return back()->withErrors([
                        'invoice_files' => $isPreInvoice
                            ? 'Solo se permite un archivo PDF por versión de la pre-factura.'
                            : 'Solo se permite un archivo por folio. Activa la carga de múltiples archivos en Configuraciones para subir varios.',
                    ]);
                }

                if (count($files) === 1) {
                    $alreadyUploaded = $sale->media()
                        ->where('collection_name', $collection)
                        ->get()
                        ->contains(fn ($media) => ($media->custom_properties['folio'] ?? null) === $documentFolio);

                    // En la pre-factura un archivo nuevo genera una versión adicional
                    // para conservar el historial; la restricción aplica a facturas.
                    if ($alreadyUploaded && ! $isPreInvoice) {
                        return back()->withErrors([
                            'invoice_files' => 'Este folio ya tiene un archivo de ese tipo. Elimínalo antes de subir otro.',
                        ]);
                    }
                }
            }
        }

        // Cada carga de pre-factura se guarda en una versión; si el folio ya tiene
        // archivos, se crea una versión nueva y se conserva la anterior.
        if ($isPreInvoice && $document) {
            $preInvoiceVersion = $document->versionForNewPrefactura($uploader['uploaded_by_name'] ?? null);

            $customProperties = array_merge($customProperties, [
                'version_id' => $preInvoiceVersion->id,
                'version_number' => $preInvoiceVersion->version_number,
            ]);
        }

        foreach ($collections as $collection => $files) {
            foreach ($files as $file) {
                $sale->addMedia($file)
                    ->withCustomProperties($customProperties)
                    ->toMediaCollection($collection);
            }
        }

        $folio = ($sale->type === 'muestra' ? 'OM-' : 'OV-') . $sale->id;
        $documentFolio = $document?->folio;

        // Tipos de archivo realmente subidos, para indicarlo en la notificación.
        $uploadedTypes = array_values(array_filter([
            $pdfFiles ? 'PDF' : null,
            $xmlFiles ? 'XML' : null,
        ]));
        $uploadedLabel = implode(' y ', $uploadedTypes);

        if ($isPreInvoice) {
            $previousStatus = $document?->status;

            if ($document) {
                // Una pre-factura actualizada inicia una revisión nueva para la
                // versión recién creada. El historial de versiones anteriores,
                // con su motivo y evidencia, se conserva intacto.
                $document->update([
                    'status' => null,
                    'review_reason' => null,
                    'reviewed_at' => null,
                    'reviewed_by_name' => null,
                    'stamping_requested_at' => null,
                    'stamping_requested_by_name' => null,
                ]);
            } else {
                // Compatibilidad con archivos sin folio asignado.
                $resetData = [
                    'pre_invoice_status' => null,
                    'pre_invoice_review_reason' => null,
                    'pre_invoice_reviewed_at' => null,
                    'pre_invoice_reviewed_by_name' => null,
                    'stamping_requested_at' => null,
                    'stamping_requested_by_name' => null,
                ];

                if ($sale->billing_status === 'Pendiente Timbrado') {
                    $resetData['billing_status'] = 'Pre-facturada';
                }

                $sale->update($resetData);
            }

            if ($sale->user && (int) $sale->user->id !== (int) $user->id) {
                $reference = $documentFolio ? "la pre-factura {$documentFolio} de la {$folio}" : "la pre-factura de la {$folio}";

                // Cuando la pre-factura se corrige tras una solicitud de cambios se le
                // pide al vendedor revisarla y marcarla como aceptada.
                $message = $previousStatus === SaleInvoiceDocument::STATUS_CHANGES_REQUESTED
                    ? "Se actualizó {$reference} con los cambios solicitados (archivo {$uploadedLabel}). Revísala y, si todo está correcto, márcala como aceptada."
                    : "Se subió o actualizó {$reference} (archivo {$uploadedLabel}). Revísala y compártela con el cliente.";

                $sale->user->notify(new SaleBillingUpdateNotification($sale, $message));
            }

            Log::info("Pre-factura adjuntada a la órden #{$sale->id} por el usuario {$user->id}");

            return back()->with('success', 'Archivo(s) de pre-factura adjuntados correctamente.');
        }

        // Al subir o reemplazar los archivos de una factura timbrada, el vendedor
        // debe confirmar de nuevo que fue entregada y que es correcta.
        $document?->update([
            'delivery_reviewed_at' => null,
            'delivery_reviewed_by_name' => null,
        ]);

        if ($sale->user && (int) $sale->user->id !== (int) $user->id) {
            $reference = $documentFolio ? "la factura {$documentFolio} de la {$folio}" : "la factura timbrada de la {$folio}";

            $sale->user->notify(new SaleBillingUpdateNotification(
                $sale,
                "Ya está disponible {$reference} (archivo {$uploadedLabel}) para su descarga."
            ));
        }

        Log::info("Archivos de factura adjuntados a la órden #{$sale->id} por el usuario {$user->id}");

        return back()->with('success', 'Archivos de factura adjuntados correctamente.');
    }

    /**
     * Elimina un archivo (PDF o XML) de las facturas o pre-facturas adjuntas a la orden.
     */
    public function destroyInvoiceMedia(Sale $sale, int $media)
    {
        abort_unless(Auth::user()->hasPermissionTo('Crear facturas'), 403, 'Solo el personal encargado de facturas puede eliminar estos archivos.');

        $invoiceMedia = $sale->media()
            ->whereKey($media)
            ->whereIn('collection_name', ['invoice_pdf', 'invoice_xml', 'pre_invoice_pdf', 'pre_invoice_xml'])
            ->firstOrFail();

        $invoiceMedia->delete();

        Log::info("Archivo de factura #{$media} eliminado de la órden #{$sale->id} por el usuario " . Auth::id());

        return back()->with('success', 'Archivo eliminado correctamente.');
    }

    /**
     * Descarga un archivo (PDF o XML) de las facturas o pre-facturas adjuntas a la orden.
     */
    public function downloadInvoiceFile(Sale $sale, int $media)
    {
        $invoiceMedia = $sale->media()
            ->whereKey($media)
            ->whereIn('collection_name', ['invoice_pdf', 'invoice_xml', 'pre_invoice_pdf', 'pre_invoice_xml'])
            ->firstOrFail();

        $path = $invoiceMedia->getPath();

        abort_unless($path && is_file($path), 404, 'El archivo no está disponible.');

        return response()->download($path, $invoiceMedia->file_name);
    }

    /**
     * Registra la revisión de una pre-factura (documento por folio): aceptada,
     * rechazada, cambios solicitados o solicitud de timbrado. El rechazo y la
     * solicitud de cambios exigen motivo y evidencia fotográfica.
     */
    public function reviewInvoiceDocument(Request $request, Sale $sale, SaleInvoiceDocument $document)
    {
        $user = Auth::user();

        // Las solicitudes las registra el vendedor dueño de la orden (o quien
        // tenga permiso para editar órdenes de venta).
        $canReview = (int) $sale->user_id === (int) $user->id
            || $user->hasAnyPermission(['Editar ordenes de venta', 'Ver todas las ventas']);

        abort_unless(
            $canReview,
            403,
            'Solo el vendedor de la orden puede registrar la revisión de la pre-factura.'
        );

        abort_unless(
            (int) $document->sale_id === (int) $sale->id && $document->type === SaleInvoiceDocument::TYPE_PRE_INVOICE,
            404
        );

        if ($sale->hasUploadedStampedInvoiceFileFor($document)) {
            return back()->withErrors([
                'pre_invoice' => 'Esta pre-factura ya tiene su factura timbrada cargada; no es posible cambiar su revisión.',
            ]);
        }

        if (! $sale->hasPreInvoiceFiles($document->folio)) {
            return back()->withErrors([
                'pre_invoice' => 'Aún no hay archivos de esta pre-factura para revisar.',
            ]);
        }

        // La evidencia siempre se valida como arreglo (máximo 2 imágenes), pero
        // se tolera una carga individual de clientes anteriores.
        $evidenceFiles = $request->file('evidence');
        $evidenceFiles = is_array($evidenceFiles)
            ? array_values(array_filter($evidenceFiles))
            : ($evidenceFiles ? [$evidenceFiles] : []);

        // La revisión aplica sobre la versión vigente del folio; las versiones
        // anteriores conservan su propio motivo y su evidencia.
        $currentVersion = $document->ensureCurrentVersion();

        // Al editar una solicitud de cambios ya registrada, la evidencia anterior se
        // conserva si el vendedor no adjunta una nueva imagen.
        $hasExistingEvidence = $sale->hasInvoiceDocumentEvidence($document->folio, (int) $currentVersion->id);
        $actionInput = $request->input('action');

        $validated = Validator::make(
            array_merge($request->except('evidence'), ['evidence' => $evidenceFiles]),
            [
                'action' => ['required', Rule::in(['accept', 'request_changes', 'request_stamping'])],
                'reason' => ['nullable', 'string', 'min:5', 'max:1000', 'required_if:action,request_changes'],
                'evidence' => [
                    'nullable',
                    'array',
                    'max:2',
                    Rule::requiredIf(fn () => $actionInput === 'accept'
                        || ($actionInput === 'request_changes' && ! $hasExistingEvidence)),
                ],
                'evidence.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            ],
            [
                'action.in' => 'Acción de revisión no válida.',
                'reason.required_if' => 'Escribe la justificación de los cambios solicitados.',
                'reason.min' => 'La justificación debe tener al menos 5 caracteres.',
                'evidence.required' => 'Adjunta al menos una evidencia fotográfica para marcar la pre-factura como aceptada o solicitar cambios.',
                'evidence.required_if' => 'Adjunta al menos una evidencia fotográfica para marcar la pre-factura como aceptada o solicitar cambios.',
                'evidence.array' => 'La evidencia debe enviarse como imágenes.',
                'evidence.max' => 'Puedes adjuntar como máximo 2 imágenes de evidencia.',
                'evidence.*.image' => 'La evidencia debe ser una imagen.',
                'evidence.*.mimes' => 'La evidencia debe ser una imagen JPG, PNG o WEBP.',
                'evidence.*.max' => 'Cada imagen de evidencia no debe superar los 10 MB.',
            ]
        )->validate();

        $action = $validated['action'];
        $editingChangeRequest = $action === 'request_changes'
            && $document->status === SaleInvoiceDocument::STATUS_CHANGES_REQUESTED;

        if ($action === 'request_stamping' && $document->status !== SaleInvoiceDocument::STATUS_ACCEPTED) {
            return back()->withErrors([
                'pre_invoice' => 'La pre-factura debe estar aceptada antes de solicitar el timbrado.',
            ]);
        }

        $reviewer = $user->name ?? 'Vendedor';
        $saleFolio = ($sale->type === 'muestra' ? 'OM-' : 'OV-') . $sale->id;
        $documentFolio = $document->folio;
        $reason = $validated['reason'] ?? null;

        $updates = [
            'reviewed_at' => now(),
            'reviewed_by_name' => $reviewer,
        ];

        switch ($action) {
            case 'accept':
                $updates += [
                    'status' => SaleInvoiceDocument::STATUS_ACCEPTED,
                    'review_reason' => null,
                    'stamping_requested_at' => null,
                    'stamping_requested_by_name' => null,
                ];
                $message = "La pre-factura {$documentFolio} de la {$saleFolio} fue ACEPTADA por {$reviewer}.";
                $successMessage = 'Pre-factura marcada como aceptada.';
                break;

            case 'request_changes':
                $updates += [
                    'status' => SaleInvoiceDocument::STATUS_CHANGES_REQUESTED,
                    'review_reason' => $reason,
                ];
                $message = "Se solicitaron CAMBIOS a la pre-factura {$documentFolio} de la {$saleFolio} por {$reviewer}. Motivo: {$reason}";
                $successMessage = $editingChangeRequest
                    ? 'Solicitud de cambios actualizada.'
                    : 'Solicitud de cambios registrada.';
                break;

            default:
                $updates += [
                    'status' => SaleInvoiceDocument::STATUS_STAMPING_REQUESTED,
                    'stamping_requested_at' => now(),
                    'stamping_requested_by_name' => $reviewer,
                ];
                $sale->update(['billing_status' => 'Pendiente Timbrado']);
                $message = "Se solicitó el TIMBRADO de la pre-factura {$documentFolio} de la {$saleFolio} por {$reviewer}.";
                $successMessage = 'Solicitud de timbrado registrada.';
                break;
        }

        $document->update($updates);
        $currentVersion->update(array_intersect_key($updates, array_flip([
            'status',
            'review_reason',
            'reviewed_at',
            'reviewed_by_name',
            'stamping_requested_at',
            'stamping_requested_by_name',
        ])));

        // La evidencia corresponde a la revisión de esta versión; las versiones
        // anteriores conservan la suya. Al solicitar el timbrado no se reemplaza.
        if (in_array($action, ['accept', 'request_changes'], true) && ! empty($evidenceFiles)) {
            $sale->clearInvoiceDocumentVersionEvidence($documentFolio, (int) $currentVersion->id);

            foreach ($evidenceFiles as $evidenceFile) {
                $sale->addMedia($evidenceFile)
                    ->withCustomProperties(array_merge([
                        'folio' => $documentFolio,
                        'document_type' => SaleInvoiceDocument::TYPE_PRE_INVOICE,
                        'version_id' => $currentVersion->id,
                        'version_number' => $currentVersion->version_number,
                    ], $this->uploaderProperties()))
                    ->toMediaCollection('pre_invoice_review_evidence');
            }
        }

        // Se notifica a todo el personal que puede ver la sección de facturación,
        // excepto a quien registró la acción.
        User::permission('Ver facturas')
            ->get()
            ->reject(fn ($notifiable) => (int) $notifiable->id === (int) $user->id)
            ->each(fn ($notifiable) => $notifiable->notify(new BillingNotification($sale, $message)));

        Log::info("Revisión de pre-factura {$documentFolio} ({$action}) registrada en la órden #{$sale->id} por el usuario {$user->id}");

        return back()->with('success', $successMessage);
    }

    /**
     * El vendedor confirma que una factura timbrada fue entregada al cliente y
     * que sus datos son correctos. Mientras no se registre, la factura aparece
     * como pendiente de revisión en el dashboard.
     */
    public function markInvoiceDelivered(Request $request, Sale $sale, SaleInvoiceDocument $document)
    {
        $user = Auth::user();

        $canReview = (int) $sale->user_id === (int) $user->id
            || $user->hasAnyPermission(['Editar ordenes de venta', 'Ver todas las ventas']);

        abort_unless(
            $canReview,
            403,
            'Solo el vendedor de la orden puede confirmar la entrega de la factura.'
        );

        abort_unless(
            (int) $document->sale_id === (int) $sale->id && $document->type === SaleInvoiceDocument::TYPE_INVOICE,
            404
        );

        if ($document->isCancelled()) {
            return back()->withErrors([
                'invoice' => 'La factura está cancelada y no requiere confirmación de entrega.',
            ]);
        }

        if (! $sale->hasInvoiceFiles($document->folio)) {
            return back()->withErrors([
                'invoice' => 'La factura aún no tiene archivos cargados para confirmar su entrega.',
            ]);
        }

        $document->update([
            'delivery_reviewed_at' => now(),
            'delivery_reviewed_by_name' => $user->name,
        ]);

        Log::info("Entrega de factura {$document->folio} confirmada en la órden #{$sale->id} por el usuario {$user->id}");

        return back()->with('success', 'Factura marcada como entregada y correcta.');
    }

    /**
     * Registra la solicitud de cancelación de una factura timbrada. La captura
     * el vendedor dueño de la orden con el motivo, la factura que la sustituye
     * y la evidencia de que el cliente lo solicitó.
     */
    public function storeInvoiceCancellationRequest(Request $request, Sale $sale)
    {
        $user = Auth::user();

        $canRequest = (int) $sale->user_id === (int) $user->id
            || $user->hasAnyPermission(['Editar ordenes de venta', 'Ver todas las ventas']);

        abort_unless(
            $canRequest,
            403,
            'Solo el vendedor de la orden puede solicitar la cancelación de la factura.'
        );

        $validated = $request->validate([
            'document_id' => ['required', 'integer'],
            'cte' => ['required', 'string', 'max:255'],
            // El folio de la factura sustituta se captura después en el modal de
            // facturación, al completar la cancelación.
            'replacement_folio' => ['nullable', 'string', 'max:255'],
            'reason_code' => ['required', Rule::in(array_keys(InvoiceCancellationRequest::REASONS))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'document_id.required' => 'Selecciona la factura que deseas cancelar.',
            'cte.required' => 'Escribe el CTE.',
            'reason_code.required' => 'Selecciona el motivo de la cancelación.',
            'reason_code.in' => 'El motivo de la cancelación no es válido.',
            'evidence.required' => 'Adjunta la evidencia fotográfica de la solicitud del cliente.',
            'evidence.image' => 'La evidencia debe ser una imagen.',
            'evidence.mimes' => 'La evidencia debe ser una imagen JPG, PNG o WEBP.',
            'evidence.max' => 'La evidencia no debe superar los 10 MB.',
        ]);

        $document = $sale->invoiceDocuments()
            ->whereKey($validated['document_id'])
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->first();

        if (! $document) {
            return back()->withErrors([
                'document_id' => 'La factura seleccionada no pertenece a esta orden.',
            ]);
        }

        $alreadyPending = $sale->cancellationRequests()
            ->where('sale_invoice_document_id', $document->id)
            ->where('status', InvoiceCancellationRequest::STATUS_PENDING)
            ->exists();

        if ($alreadyPending) {
            return back()->withErrors([
                'document_id' => 'Ya existe una solicitud de cancelación pendiente para esta factura.',
            ]);
        }

        $cancellation = $sale->cancellationRequests()->create([
            'sale_invoice_document_id' => $document->id,
            'folio' => $document->folio,
            'cte' => $validated['cte'],
            'replacement_folio' => $validated['replacement_folio'] ?? null,
            'reason_code' => $validated['reason_code'],
            'notes' => $validated['notes'] ?? null,
            'status' => InvoiceCancellationRequest::STATUS_PENDING,
            'requested_by_id' => $user->id,
            'requested_by_name' => $user->name,
            'requested_at' => now(),
        ]);

        $cancellation->addMediaFromRequest('evidence')
            ->withCustomProperties($this->uploaderProperties())
            ->toMediaCollection('request_evidence');

        $saleFolio = ($sale->type === 'muestra' ? 'OM-' : 'OV-') . $sale->id;
        $message = "Se solicitó la CANCELACIÓN de la factura {$document->folio} de la {$saleFolio}. "
            . "Motivo: {$cancellation->reason_label}.";

        User::permission('Crear facturas')
            ->get()
            ->reject(fn ($notifiable) => (int) $notifiable->id === (int) $user->id)
            ->each(fn ($notifiable) => $notifiable->notify(new BillingNotification($sale, $message)));

        Log::info("Solicitud de cancelación de factura {$document->folio} registrada en la órden #{$sale->id} por el usuario {$user->id}");

        return back()->with('success', 'Solicitud de cancelación de factura registrada correctamente.');
    }

    /**
     * Permite al vendedor corregir una solicitud de cancelación mientras siga
     * pendiente (por ejemplo, si capturó mal el CTE, el motivo o la evidencia).
     */
    public function updateInvoiceCancellationRequest(Request $request, Sale $sale, InvoiceCancellationRequest $cancellationRequest)
    {
        $user = Auth::user();

        $canRequest = (int) $sale->user_id === (int) $user->id
            || $user->hasAnyPermission(['Editar ordenes de venta', 'Ver todas las ventas']);

        abort_unless(
            $canRequest,
            403,
            'Solo el vendedor de la orden puede editar la solicitud de cancelación.'
        );

        abort_unless((int) $cancellationRequest->sale_id === (int) $sale->id, 404);

        if (! $cancellationRequest->isPending()) {
            return back()->withErrors([
                'cancellation_request' => 'Solo se puede editar una solicitud de cancelación pendiente.',
            ]);
        }

        $validated = $request->validate([
            'cte' => ['required', 'string', 'max:255'],
            'reason_code' => ['required', Rule::in(array_keys(InvoiceCancellationRequest::REASONS))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_evidence' => ['nullable', 'array'],
            'remove_evidence.*' => ['integer'],
        ], [
            'cte.required' => 'Escribe el CTE.',
            'reason_code.required' => 'Selecciona el motivo de la cancelación.',
            'reason_code.in' => 'El motivo de la cancelación no es válido.',
            'evidence.image' => 'La evidencia debe ser una imagen.',
            'evidence.mimes' => 'La evidencia debe ser una imagen JPG, PNG o WEBP.',
            'evidence.max' => 'La evidencia no debe superar los 10 MB.',
        ]);

        $removeEvidenceIds = collect($validated['remove_evidence'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        // Debe quedar al menos una evidencia: la anterior que no se elimine o una nueva.
        $remainingEvidence = $cancellationRequest->getMedia('request_evidence')
            ->reject(fn ($media) => in_array((int) $media->id, $removeEvidenceIds, true));

        if (! $request->hasFile('evidence') && $remainingEvidence->isEmpty()) {
            return back()->withErrors([
                'evidence' => 'Adjunta la evidencia fotográfica de la solicitud del cliente.',
            ]);
        }

        $cancellationRequest->update([
            'cte' => $validated['cte'],
            'reason_code' => $validated['reason_code'],
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->hasFile('evidence')) {
            $cancellationRequest->clearMediaCollection('request_evidence');
            $cancellationRequest->addMediaFromRequest('evidence')
                ->withCustomProperties($this->uploaderProperties())
                ->toMediaCollection('request_evidence');
        } elseif (! empty($removeEvidenceIds)) {
            $cancellationRequest->getMedia('request_evidence')
                ->filter(fn ($media) => in_array((int) $media->id, $removeEvidenceIds, true))
                ->each(fn ($media) => $media->delete());
        }

        $saleFolio = ($sale->type === 'muestra' ? 'OM-' : 'OV-') . $sale->id;
        $message = "Se ACTUALIZÓ la solicitud de CANCELACIÓN de la factura {$cancellationRequest->folio} de la {$saleFolio}. "
            . "Motivo: {$cancellationRequest->reason_label}.";

        User::permission('Crear facturas')
            ->get()
            ->reject(fn ($notifiable) => (int) $notifiable->id === (int) $user->id)
            ->each(fn ($notifiable) => $notifiable->notify(new BillingNotification($sale, $message)));

        Log::info("Solicitud de cancelación de factura {$cancellationRequest->folio} actualizada en la órden #{$sale->id} por el usuario {$user->id}");

        return back()->with('success', 'Solicitud de cancelación actualizada correctamente.');
    }

    /**
     * Elimina una orden de venta y revierte el stock comprometido.
     */
    public function destroy(Sale $sale)
    {
        DB::beginTransaction();
        try {
            // Solo revertimos stock para las órdenes de tipo 'venta'
            if ($sale->type === 'venta') {
                $this->saleStock->revert($sale);
            }

            // Si la orden se creó desde una cotización, limpiar el sale_id en la cotización
            if ($sale->quote_id) {
                Quote::where('id', $sale->quote_id)->update(['sale_id' => null]);
            }

            // Si la orden provino de un seguimiento de muestra, liberar el vínculo
            SampleTracking::where('sale_id', $sale->id)->update(['sale_id' => null]);

            // Revertir las piezas de "Muestras y regalos" comprometidas por la orden
            if ($sale->type === 'muestra') {
                $this->revertMuestraStockForSale($sale);
            }

            // Eliminar la orden y sus relaciones
            $sale->delete();

            DB::commit();
            
            Log::info("Órden #{$sale->id} eliminada por el usuario " . auth()->id());
            return redirect()->route('sales.index')->with('success', 'Órden eliminada exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al eliminar la órden #{$sale->id}: " . $e->getMessage());
            return back()->withErrors(['generic_error' => 'Ocurrió un error al eliminar la orden.']);
        }
    }

    /**
     * Elimina masivamente las órdenes de venta y revierte el stock comprometido para cada una.
     */
    public function massiveDelete(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:sales,id',
        ]);

        DB::beginTransaction();
        try {
            foreach ($request->ids as $id) {
                $sale = Sale::find($id);
                if ($sale) {
                    // Solo revertimos stock para las órdenes de tipo 'venta'
                    if ($sale->type === 'venta') {
                        $this->saleStock->revert($sale);
                    }
                    // Si la orden se creó desde una cotización, limpiar el sale_id en la cotización
                    if ($sale->quote_id) {
                        Quote::where('id', $sale->quote_id)->update(['sale_id' => null]);
                    }
                    // Si la orden provino de un seguimiento de muestra, liberar el vínculo
                    SampleTracking::where('sale_id', $sale->id)->update(['sale_id' => null]);
                    // Revertir las piezas de "Muestras y regalos" comprometidas por la orden
                    if ($sale->type === 'muestra') {
                        $this->revertMuestraStockForSale($sale);
                    }
                    $sale->delete();
                }
            }

            DB::commit();

            Log::info("Eliminación masiva de órdenes por el usuario " . auth()->id() . ". IDs: " . implode(', ', $request->ids));
            return redirect()->route('sales.index')->with('success', 'Órdenes eliminadas exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error en la eliminación masiva de órdenes: " . $e->getMessage());
            return back()->withErrors(['generic_error' => 'Ocurrió un error al eliminar las órdenes.']);
        }
    }

    public function getMatches(Request $request)
    {
        $query = $request->input('query');

        // Realiza la búsqueda
        $sales = Sale::with([
                'user:id,name', 
                'branch', 
                'saleProducts.product:id,name,cost',
                'quote:id,root_quote_id',
                // Agregamos las relaciones necesarias para el tooltip de cambios
                'productExchanges.returnedProduct:id,name',
                'productExchanges.newProduct:id,name',
                // Datos del checklist de avance: testigos/OCE, facturas y producción.
                'media',
                'invoiceDocuments',
                'productions.tasks',
                'shipments' => function ($shipmentQuery) {
                    $shipmentQuery->select('id', 'sale_id', 'status', 'shipping_company', 'tracking_guide', 'promise_date')
                        ->with('media');
                }
            ])
            ->latest()
            ->where(function ($q) use ($query) {
                $q->where('id', 'like', "%{$query}%")
                ->orWhere('status', 'like', "%{$query}%")
                ->orWhereHas('user', function ($parentQuery) use ($query) {
                    $parentQuery->where('name', 'like', "%{$query}%");
                })
                ->orWhereHas('branch', function ($userquery) use ($query) {
                    $userquery->where('name', 'like', "%{$query}%");
                });
            })
            ->select('id', 'currency', 'branch_id', 'quote_id', 'user_id', 'type', 'status', 'oce_status', 'total_amount', 'created_at', 'is_high_priority', 'authorized_user_name', 'authorized_at', 'pre_invoice_folio', 'stamped_invoice_folio', 'billing_status', 'promise_date')
            ->get();

        // Misma lógica del index: root_quote_id para mostrar, active version para enlazar
        $quoteIds = $sales->pluck('quote_id')->unique()->filter();
        if ($quoteIds->isNotEmpty()) {
            $quotesData = Quote::whereIn('id', $quoteIds)
                ->select('id', 'root_quote_id')
                ->get()
                ->keyBy('id');

            $rootIds = $quotesData->pluck('root_quote_id')->unique()->filter();
            $activeVersions = collect();
            if ($rootIds->isNotEmpty()) {
                $activeVersions = Quote::whereIn('root_quote_id', $rootIds)
                    ->where('is_active', true)
                    ->select('id', 'root_quote_id')
                    ->orderBy('version', 'desc')
                    ->get()
                    ->keyBy('root_quote_id');
            }

            $sales->each(function ($sale) use ($quotesData, $activeVersions) {
                if ($sale->quote_id && isset($quotesData[$sale->quote_id])) {
                    $rootId = $quotesData[$sale->quote_id]->root_quote_id;
                    $sale->quote_root_id = $rootId;
                    $sale->quote_active_id = $activeVersions->get($rootId)?->id ?? $sale->quote_id;
                }
            });
        }

        // Seguimiento de muestra vinculado (para órdenes de tipo muestra/regalo: MUE-xxxx)
        $sampleTrackingBySale = SampleTracking::whereIn('sale_id', $sales->pluck('id'))
            ->select('id', 'sale_id', 'status', 'will_be_returned')
            ->get()
            ->keyBy('sale_id');

        $sales->each(function ($sale) use ($sampleTrackingBySale) {
            $tracking = $sampleTrackingBySale->get($sale->id);
            $sale->sample_tracking_id = $tracking?->id;
            $sale->sample_tracking_status = $tracking?->status;
            $sale->sample_tracking_will_be_returned = $tracking?->will_be_returned;
        });

        return response()->json(['items' => $sales], 200);
    }

    public function authorizeSale(Sale $sale)
    {
        $fields = ['status', 'authorized_user_name', 'authorized_at'];
        $oldValues = $this->authorizationSnapshot($sale, $fields);

        // La auditoría automática se desactiva para registrar una única acción "authorized"
        Sale::withoutAuditing(function () use ($sale) {
            $sale->update([
                'authorized_user_name' => auth()->user()->name,
                'authorized_at' => now(),
                // Al reautorizar una órden que ya avanzó (producción, envío) se conserva su estatus;
                // las órdenes de muestra/regalo mantienen su comportamiento original.
                'status' => ($sale->status === 'Pendiente' || $sale->type === 'muestra') ? 'Autorizada' : $sale->status,
                // Al autorizarla manualmente ya no queda pendiente la reautorización por edición.
                'authorization_withdrawn_for_edit' => false,
            ]);
        });

        $this->recordAuthorizationAudit($sale, $oldValues, $this->authorizationSnapshot($sale, $fields));

        $sale->loadMissing(['productions', 'saleProducts']);
        $sale->registerShippingEntries();

        $sale->load(['user', 'quote.user']);

        // Se notifica a los creadores involucrados: quien creó la orden de venta y, cuando
        // la orden proviene de una cotización, también quien creó esa cotización.
        $sale_folio = ($sale->type === 'muestra' ? 'OM-' : 'OV-') . str_pad($sale->id, 4, "0", STR_PAD_LEFT);

        collect([$sale->user, $sale->quote?->user])
            ->filter()
            ->unique('id')
            ->reject(fn ($user) => (int) $user->id === (int) auth()->id())
            ->each(fn ($user) => $user->notify(new SaleAuthorizedNotification(
                'Orden autorizada', // Título de la notificación
                $sale_folio, // Folio para mostrar
                $sale->type, // El tipo de orden ('venta' o 'stock')
                route('sales.show', $sale->id) // URL para redirigir al usuario
            )));

        return response()->json(['message' => 'Orden autorizada', 'item' => $sale]);
    }

    /**
     * Retira la autorización de la órden para habilitar su edición (permiso "Autorizar edición de
     * ordenes de venta"). Al guardar la edición la órden se autoriza de nuevo automáticamente y se
     * conserva el nombre de quien la autorizó originalmente (solo se limpia 'authorized_at').
     *
     * Estatus (comportamiento híbrido):
     *  - "Autorizada" pasa a "Pendiente" (queda pendiente de autorización).
     *  - Si la órden ya avanzó (En Proceso, En Producción, Enviada, etc.) conserva su estatus, y
     *    la reautorización tampoco lo sobrescribe.
     */
    public function unauthorizeSale(Request $request, Sale $sale)
    {
        if (!$request->user()->can('Autorizar edición de ordenes de venta')) {
            abort(403, 'No tienes permiso para autorizar la edición de órdenes de venta.');
        }

        if ($sale->authorized_at === null) {
            return response()->json(['message' => 'La orden no está autorizada.'], 409);
        }

        // Solo se retira la fecha de autorización: el nombre de quien autorizó se
        // conserva para saber siempre quién la aprobó originalmente. Al guardar la
        // edición la orden se autoriza de nuevo automáticamente.
        $sale->update([
            'authorized_at' => null,
            'status' => $sale->status === 'Autorizada' ? 'Pendiente' : $sale->status,
            'authorization_withdrawn_for_edit' => true,
        ]);

        Log::info("Autorización retirada de la órden #{$sale->id} por el usuario " . auth()->id());

        return response()->json(['message' => 'Autorización retirada: la órden ya puede editarse y se autorizará de nuevo al guardar los cambios', 'item' => $sale]);
    }

    /**
     * Autoriza de nuevo la órden después de la edición que se hizo con la autorización
     * retirada, sin importar qué usuario realice la edición. Se conserva el nombre de
     * quien autorizó originalmente y se registra la acción "authorized" en el historial.
     */
    private function reauthorizeAfterEdit(Sale $sale): void
    {
        $fields = ['status', 'authorized_user_name', 'authorized_at'];
        $oldValues = $this->authorizationSnapshot($sale, $fields);

        Sale::withoutAuditing(function () use ($sale) {
            $sale->update([
                'authorized_at' => now(),
                // Si la órden ya avanzó (producción, envío) conserva su estatus.
                'status' => $sale->status === 'Pendiente' ? 'Autorizada' : $sale->status,
                'authorization_withdrawn_for_edit' => false,
            ]);
        });

        $this->recordAuthorizationAudit($sale, $oldValues, $this->authorizationSnapshot($sale, $fields));

        Log::info("Órden #{$sale->id} reautorizada automáticamente tras su edición por el usuario " . auth()->id());
    }

    /**
     * Muestra una vista de impresión para la orden de venta.
     *
     * @param  \App\Models\Sale  $sale
     * @return \Inertia\Response
     */
    public function print(Sale $sale)
    {
        $sale->load([
            'branch:id,name',
            'branch.contacts:id,name', // Sucursal del cliente y sus contactos
            'user:id,name',            // Usuario que creó la venta
            'saleProducts.product:id,name,code,measure_unit', // Productos de la venta y su info del catálogo
            'saleProducts.product.media', // Productos de la venta y su info del catálogo
            'shipments.shipmentProducts'       // Envíos o parcialidades de la venta
        ]);

        // return $sale;
        return Inertia::render('Sale/Print', [
            'sale' => $sale
        ]);
    }

    /**
     * Recupera todas las ventas (id, nombre de cliente) para mostrarla en el show de ventas.
     *
     * @param  \App\Models\Sale  $sale
     * @return \Inertia\Response
     */
    public function fetchAll()
    {
        $sales = Sale::with('branch:id,name')
                    ->select('id', 'branch_id', 'type')
                    ->orderBy('id', 'desc')
                    ->take(200)
                    ->get()
                    ->map(function ($sale) {
                        return [
                            'id' => $sale->id,
                            // Folio: OM- para muestra/regalo, OS- para stock y OV- para ventas.
                            'name' => ($sale->type === 'stock' ? 'OS-' : ($sale->type === 'muestra' ? 'OM-' : 'OV-')) . str_pad($sale->id, 4, "0", STR_PAD_LEFT) . ' - ' . ($sale->branch ? $sale->branch->name : 'Sin cliente'),
                        ];
                    });
        return response()->json($sales);
    }

    /**
     * Descuenta del stock las piezas de los productos de la categoría "Muestras y regalos"
     * en una orden de tipo muestra/regalo. No se genera producción: solo se comprometen
     * las piezas disponibles del inventario.
     *
     * quantity_to_produce guarda la parte que NO había en stock (permite revertir exacto).
     */
    private function applyMuestraStockForSale(Sale $sale): void
    {
        $sale->load('saleProducts.product.storages');

        foreach ($sale->saleProducts as $saleProduct) {
            $product = $saleProduct->product;

            if (!$product || $product->product_type !== MuestraProductService::PRODUCT_TYPE) {
                continue; // Los productos de catálogo no mueven inventario en una muestra
            }

            $storage = $product->storages->first();
            $deducted = 0;

            if ($storage && $storage->quantity > 0) {
                $deducted = min($saleProduct->quantity, $storage->quantity);

                if ($deducted > 0) {
                    $storage->decrement('quantity', $deducted);

                    StockMovement::record([
                        'product_id' => $product->id,
                        'storage_id' => $storage->id,
                        'quantity_change' => $deducted,
                        'type' => 'Salida',
                        'notes' => "Descuento por Orden de Venta (Muestra/Regalo) #{$sale->id}",
                    ]);
                }
            }

            $saleProduct->update(['quantity_to_produce' => $saleProduct->quantity - $deducted]);
        }
    }

    /**
     * Revierte el descuento de stock de las piezas de "Muestras y regalos" de una orden.
     */
    private function revertMuestraStockForSale(Sale $sale): void
    {
        app(MuestraProductService::class)->revertSaleStock($sale);
    }

    public function branchSales(Branch $branch)
    {
        // Carga las ventas con las relaciones necesarias para la tabla
        $sales = $branch->sales()
            ->with([
                'user:id,name', 
                'saleProducts.product:id,name,cost', // Necesario para calcular utilidad (append)
                'invoice:id,folio,sale_id',          // Para mostrar folio de factura
                // --- Relaciones para el indicador de cambios ---
                'productExchanges.returnedProduct:id,name',
                'productExchanges.newProduct:id,name'
            ])
            ->latest() // Ordena por las más recientes
            ->take(20) // Limita a las 20 más recientes
            ->get([
                'id', 
                'branch_id', 
                'quote_id', 
                'user_id', 
                'invoice_id', // Agregado: necesario para v-if="scope.row.invoice_id"
                'type', 
                'status', 
                'total_amount', 
                'currency',   // Agregado: necesario para mostrar el símbolo correcto
                'created_at', 
                'authorized_user_name', 
                'authorized_at'
            ]);

        return response()->json($sales);
    }

    public function qualityCertificate(Sale $sale)
    {
       // Carga todas las relaciones necesarias para evitar consultas N+1
        $sale->load(['branch', 'contact', 'saleProducts.product']);

        return inertia('Sale/QualityCertificate', [
            'sale' => $sale
        ]);
    }

    public function clone(Sale $sale)
    {
        DB::beginTransaction();

        try {
            // 1. REPLICAR LA ORDEN PRINCIPAL
            $newSale = $sale->replicate();
            $newSale->status = 'Pendiente';
            $newSale->user_id = auth()->id();
            $newSale->authorized_at = null;
            $newSale->authorized_user_name = null;
            $newSale->authorization_withdrawn_for_edit = false;
            $newSale->created_at = now();
            $newSale->updated_at = now();
            
            // Opcional: Agregar indicador de copia en notas u OCE name
            // $newSale->notes = $newSale->notes . " (Copia de #{$sale->id})";

            $newSale->save();

            // Mapa para relacionar ID producto original -> ID nuevo sale_product (para envíos)
            $productToNewSaleProductId = [];

            // 2. REPLICAR PRODUCTOS Y RECALCULAR STOCK
            // Cargamos los productos originales
            $originalProducts = $sale->saleProducts;

            foreach ($originalProducts as $originalItem) {
                // Crear copia del item
                $newItem = $originalItem->replicate();
                $newItem->sale_id = $newSale->id;
                $newItem->quantity_produced = 0;
                $newItem->quantity_shipped = 0;
                // Inicialmente ponemos todo para producir, la lógica de abajo ajustará esto
                $newItem->quantity_to_produce = $newSale->type === 'muestra' ? 0 : $newItem->quantity;
                $newItem->created_at = now();
                $newItem->updated_at = now();
                $newItem->save();

                $productToNewSaleProductId[$originalItem->product_id] = $newItem->id;
            }

            // 2a. DESCONTAR STOCK DE LA COPIA (incluye faltantes/adeudos de la nueva orden).
            // Las órdenes de muestra/regalo no mueven inventario ni generan producción.
            if ($newSale->type !== 'muestra') {
                $this->saleStock->apply($newSale);
            }

            // 2b. DESCONTAR LAS PIEZAS DE "MUESTRAS Y REGALOS" DE LA COPIA
            if ($newSale->type === 'muestra') {
                $this->applyMuestraStockForSale($newSale);
            }

            // 3. REPLICAR ENVÍOS (Solo si existen)
            if ($sale->shipments->isNotEmpty()) {
                foreach ($sale->shipments as $shipment) {
                    $newShipment = $shipment->replicate();
                    $newShipment->sale_id = $newSale->id;
                    $newShipment->status = 'Pendiente';
                    $newShipment->tracking_guide = null; // Limpiamos guía por si acaso
                    $newShipment->created_at = now();
                    $newShipment->updated_at = now();
                    $newShipment->save();

                    // Replicar productos del envío
                    foreach ($shipment->shipmentProducts as $sp) {
                        // Necesitamos saber qué producto era para buscar su nuevo ID en la nueva venta
                        // Asumimos que shipmentProduct tiene relación 'saleProduct' definida
                        $originalProductId = $sp->saleProduct->product_id;

                        if (isset($productToNewSaleProductId[$originalProductId])) {
                            $newSp = $sp->replicate();
                            $newSp->shipment_id = $newShipment->id;
                            $newSp->sale_product_id = $productToNewSaleProductId[$originalProductId];
                            $newSp->created_at = now();
                            $newSp->updated_at = now();
                            $newSp->save();
                        }
                    }
                }
            }

            DB::commit();
            
            Log::info("Órden #{$sale->id} clonada exitosamente a nueva orden #{$newSale->id} por usuario " . auth()->id());

            // Redirigir a la vista de edición o detalle de la nueva venta
            return redirect()->route('sales.show', $newSale->id);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al clonar la orden {$sale->id}: " . $e->getMessage());
            return back()->withErrors(['error' => 'Ocurrió un error al clonar la orden: ' . $e->getMessage()]);
        }
    }

    /**
     * Propiedades que identifican al usuario que subió un archivo. Se guardan en
     * el media para poder mostrarlo en el historial de la orden.
     */
    private function uploaderProperties(): array
    {
        return [
            'uploaded_by_id' => Auth::id(),
            'uploaded_by_name' => Auth::user()?->name,
        ];
    }
}
