<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteProduct;
use App\Models\SaleProduct;
use App\Models\User;
use App\Notifications\ApprovalQuoteNotification;
use App\Notifications\NewQuoteForApprovalNotification;
use App\Services\BranchGroupService;
use App\Traits\RecordsAuthorizationAudit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    use RecordsAuthorizationAudit;

    public function __construct(private BranchGroupService $branchGroups)
    {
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
        $showAll = $view !== 'mias' && $user->hasPermissionTo('Ver todas las cotizaciones');
        $filterPending = $request->query('filter') === 'pending'; // Pendiente de seguimiento (autorizada sin respuesta del cliente)
        $filterPendingAuth = $request->query('filter') === 'pending_authorization'; // Pendiente por autorizar
        $query = Quote::query();

        $query->where('is_active', true);

        if (!$showAll) {
            $query->where('user_id', Auth::id());
        }

        // Filtro: Pendiente de seguimiento (autorizadas sin respuesta del cliente)
        if ($filterPending) {
            $query->whereNotNull('authorized_at')
                  ->whereNull('customer_responded_at');
        }

        // Filtro: Pendiente por autorizar (aún no autorizadas)
        if ($filterPendingAuth) {
            $query->whereNull('authorized_at');
        }

        $query->withCount('allVersions');

        // NOTA IMPORTANTE: Cambiamos 'products' por 'quoteProducts.product' para que traiga
        // la relación correcta (incluso los custom) y no ignore los productos "al vuelo".
        // Recuerda ajustar la vista Index si accede directo a 'products'.
        $quotes = $query->with(['branch:id,name,status', 'user:id,name', 'sale:id', 'authorizedBy:id,name', 'quoteProducts.product:id,name,cost', 'quoteProducts.media'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // Buscar OV vinculadas a CUALQUIER versión de la misma familia (misma root_quote_id).
        // Así, aunque la versión activa no tenga sale_id, se muestra la OV si alguna
        // versión hermana la tiene.
        $rootIds = $quotes->pluck('root_quote_id')->unique()->filter();
        if ($rootIds->isNotEmpty()) {
            $familySales = Quote::whereIn('root_quote_id', $rootIds)
                ->whereNotNull('sale_id')
                ->select('root_quote_id', 'sale_id')
                ->orderBy('id', 'desc')
                ->get()
                ->keyBy('root_quote_id');

            $quotes->each(function ($quote) use ($familySales) {
                $familySale = $familySales->get($quote->root_quote_id);
                // Solo sobrescribimos si el modelo actual NO tiene sale_id propio
                // y alguna versión hermana sí lo tiene.
                if (!$quote->sale_id && $familySale) {
                    $quote->sale_id = $familySale->sale_id;
                }
            });
        }

        return Inertia::render('Quote/Index', [
            'quotes' => $quotes,
            'filters' => [
                'view' => $view,
                'filter' => $request->query('filter'),
            ],
        ]);
    }

    public function create()
    {
        // Modificado: Solo traemos productos padre que sean vendibles,
        // y precargamos sus variantes (y las imágenes de las variantes).
        $catalogProducts = Product::whereNull('archived_at')
            ->where('is_sellable', true)
            ->whereNull('parent_id')
            ->select('id', 'name', 'code')
            ->with(['variants' => function($q) {
                $q->where('is_sellable', true)
                  ->whereNull('archived_at')
                  ->select('id', 'name', 'code', 'parent_id');
            }, 'variants.media'])
            ->get();

        $branches = Branch::select('id', 'name', 'status', 'account_manager_id')
            ->with('accountManager:id,name')
            ->get();

        return Inertia::render('Quote/Create', [
            'catalogProducts' => $catalogProducts,
            'branches' => $branches,
        ]);
    }

    public function store(Request $request)
    {
        $requiresTooling = collect($request->products)->contains(function ($product) {
            $isCustom = filter_var($product['is_custom'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $isRestock = filter_var($product['is_restock'] ?? false, FILTER_VALIDATE_BOOLEAN);
            
            // Requiere herramental si NO ES resurtido (primera venta) O si ES custom (nuevo fuera de catálogo)
            return !$isRestock || $isCustom;
        });

        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'receiver' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'currency' => 'required|string|max:3',
            'tooling_cost' => [
                $requiresTooling ? 'required' : 'nullable',
                function ($attribute, $value, $fail) use ($requiresTooling) {
                    if ($requiresTooling && $value !== null) {
                        // Filtramos para obtener el número en caso de que incluyan texto como "USD" o "MXN"
                        $numericValue = (float) filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
                        if ($numericValue <= 0) {
                            $fail('El costo de herramental debe ser mayor a 0 debido a que hay productos nuevos o de primera venta (no resurtido).');
                        }
                    }
                }
            ],
            'freight_cost' => 'required_unless:freight_option,El cliente manda la guia,Client sends the shipping label,Por cuenta del cliente,Paid by the client|nullable|numeric|min:0',
            'freight_option' => 'required|string',
            'first_production_days' => 'required|string',
            'validity' => 'nullable|string|max:255',
            'has_early_payment_discount' => 'nullable|boolean',
            'early_payment_discount_amount' => ['exclude_unless:has_early_payment_discount,true', 'required', 'numeric', 'min:1', 'max:100'],
            'has_low_price' => 'nullable|boolean',
            'products' => 'required|array|min:1',
            'products.*.id' => 'nullable|exists:products,id',
            'products.*.is_custom' => 'required|boolean',
            'products.*.is_restock' => 'nullable|boolean',
            'products.*.custom_name' => 'nullable|string',
            'products.*.custom_cost' => 'nullable|numeric|min:0',
            'products.*.image' => 'nullable|file|image|max:2048',
            'products.*.quantity' => 'required|numeric|min:0.01',
            'products.*.unit_price' => 'required|numeric|min:0',
            'products.*.notes' => 'nullable|string',
            'products.*.customization_details' => 'nullable|array',
            'products.*.has_low_price' => 'nullable|boolean',
            'products.*.low_price_reason' => 'nullable|string',
            'products.*.low_price_evidence' => 'nullable|file|image|max:4096',
        ]);

        $this->validateLowPriceEvidence($request, false);

        $quote = null;

        DB::transaction(function () use ($request, &$quote) {
            $quote = new Quote();
            $quote->user_id = auth()->id();
            $quote->branch_id = $request->branch_id;
            $quote->receiver = $request->receiver;
            $quote->department = $request->department;
            $quote->currency = $request->currency;
            $quote->tooling_cost = $request->tooling_cost;
            $quote->is_tooling_cost_stroked = filter_var($request->is_tooling_cost_stroked, FILTER_VALIDATE_BOOLEAN);
            $quote->freight_cost = $request->freight_cost;
            $quote->is_freight_cost_stroked = filter_var($request->is_freight_cost_stroked, FILTER_VALIDATE_BOOLEAN);
            $quote->freight_option = $request->freight_option;
            $quote->first_production_days = $request->first_production_days;
            $quote->validity = $request->validity;
            $quote->notes = $request->notes;
            $quote->is_spanish_template = filter_var($request->is_spanish_template, FILTER_VALIDATE_BOOLEAN);
            $quote->show_breakdown = filter_var($request->show_breakdown, FILTER_VALIDATE_BOOLEAN);
            $quote->has_early_payment_discount = filter_var($request->has_early_payment_discount, FILTER_VALIDATE_BOOLEAN);
            $quote->early_payment_discount_amount = $request->early_payment_discount_amount ?? 0;
            
            $quote->has_low_price = filter_var($request->has_low_price, FILTER_VALIDATE_BOOLEAN);

            $quote->version = 1;
            $quote->is_active = true;
            $quote->status = 'Esperando respuesta';

            $quote->save();
            $quote->root_quote_id = $quote->id;
            $quote->save();

            foreach ($request->products as $product) {
                $isCustom = filter_var($product['is_custom'] ?? false, FILTER_VALIDATE_BOOLEAN);

                $quoteProduct = $quote->quoteProducts()->create([
                    'product_id' => $isCustom ? null : $product['id'],
                    'custom_name' => $isCustom ? ($product['custom_name'] ?? null) : null,
                    'custom_cost' => $isCustom ? ($product['custom_cost'] ?? 0) : null,
                    'custom_measure_unit' => $isCustom ? ($product['custom_measure_unit'] ?? null) : null,
                    'quantity' => $product['quantity'],
                    'unit_price' => $product['unit_price'],
                    'notes' => $product['notes'] ?? null,
                    'show_image' => filter_var($product['show_image'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'customization_details' => !empty($product['customization_details']) ? $product['customization_details'] : null,
                    'customer_approval_status' => 'Aprobado',
                    'has_low_price' => filter_var($product['has_low_price'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'low_price_reason' => $product['low_price_reason'] ?? null,
                    // Aseguramos que los productos nuevos se guarden con is_restock en false para consistencia
                    'is_restock' => $isCustom ? false : filter_var($product['is_restock'] ?? false, FILTER_VALIDATE_BOOLEAN), 
                ]);

                if ($isCustom && isset($product['image']) && $product['image'] instanceof \Illuminate\Http\UploadedFile) {
                    $quoteProduct->addMedia($product['image'])->toMediaCollection('custom_product_images');
                }

                if (filter_var($product['has_low_price'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    && isset($product['low_price_evidence'])
                    && $product['low_price_evidence'] instanceof UploadedFile) {
                    $quoteProduct->addMedia($product['low_price_evidence'])->toMediaCollection('low_price_evidence');
                }
            }
            
            if ($quote) {
                $usersToNotify = User::permission('Autorizar ordenes de venta')->get();
                if ($usersToNotify->isNotEmpty()) {
                    Notification::send($usersToNotify, new NewQuoteForApprovalNotification($quote));
                }
            }
        });

        return Redirect::route('quotes.index')->with('success', 'Cotización (v1) creada exitosamente.');
    }

    public function show(Quote $quote)
    {
        $quote->load('branch.parent');
        // Misma sucursal (matriz o líder de grupo) donde se escriben los precios.
        $productSourceBranch = $this->branchGroups->getProductTargetBranch($quote->branch);

        // Las sucursales hijas heredan la razón social de su matriz cuando no
        // cuentan con una propia.
        if ($quote->branch) {
            $quote->branch->business_name = $this->branchGroups->resolveBusinessName($quote->branch);
            $quote->branch->unsetRelation('parent');
        }

        $quote->load([
            'user', 
            'authorizedBy',
            'quoteProducts.media',
            'quoteProducts.product.media',
            'quoteProducts.product.parent.media',
            'quoteProducts.product.priceHistory' => function ($query) use ($productSourceBranch) {
                $query->where('branch_id', $productSourceBranch->id)
                      ->with('user:id,name')
                      ->orderBy('valid_from', 'desc');
            },
            'quoteProducts.product.volumePrices' => function ($query) use ($productSourceBranch) {
                $query->where('branch_id', $productSourceBranch->id)
                      ->orderBy('min_quantity');
            }
        ]);
        
        $allVersions = $quote->allVersions()
                            ->select('id', 'version', 'created_at', 'root_quote_id', 'status') 
                            ->get();

        $currentIndex = $allVersions->search(function ($v) use ($quote) {
            return $v->id == $quote->id;
        });

        $prev_version_id = $allVersions->get($currentIndex - 1)?->id; 
        $next_version_id = $allVersions->get($currentIndex + 1)?->id; 

        $quotes = Quote::orderBy('id')->get();
        $currentQuoteIndex = $quotes->search(function ($q) use ($quote) {
            return $q->id == $quote->id;
        });
        
        $nextQuote = $quotes->get(($currentQuoteIndex + 1) % $quotes->count());
        $prevQuote = $quotes->get(($currentQuoteIndex - 1 + $quotes->count()) % $quotes->count());

        return Inertia::render('Quote/Show', [
            'quote' => $quote,
            'allVersions' => $allVersions,
            'next_version_id' => $next_version_id,
            'prev_version_id' => $prev_version_id,
            'next_quote' => $nextQuote->id,
            'prev_quote' => $prevQuote->id,
            'salesHistories' => $this->getProductSalesHistory($quote),
        ]);
    }

    /**
     * Últimas 10 ventas de cada producto de catálogo incluido en la cotización.
     *
     * El historial se comparte entre las sucursales que comparten catálogo con el
     * cliente (miembros del mismo grupo y sucursales de la misma familia), ya que
     * todas manejan los mismos productos.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function getProductSalesHistory(Quote $quote): array
    {
        $productIds = $quote->quoteProducts
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->values();

        if ($productIds->isEmpty() || !$quote->branch) {
            return [];
        }

        $branchIds = $this->branchGroups->getRelatedBranchIds($quote->branch);

        return $productIds->mapWithKeys(function ($productId) use ($branchIds) {
            $sales = SaleProduct::query()
                ->join('sales', 'sales.id', '=', 'sale_products.sale_id')
                ->join('branches', 'branches.id', '=', 'sales.branch_id')
                ->leftJoin('users', 'users.id', '=', 'sales.user_id')
                ->where('sale_products.product_id', $productId)
                ->whereIn('sales.branch_id', $branchIds)
                ->where('sales.type', 'venta')
                ->where('sales.status', '!=', 'Cancelada')
                ->orderByDesc('sales.created_at')
                ->limit(10)
                ->get([
                    'sale_products.quantity',
                    'sale_products.price',
                    'sales.id as sale_id',
                    'sales.created_at',
                    'sales.currency',
                    'branches.name as branch_name',
                    'users.name as user_name',
                ])
                ->map(fn ($sale) => [
                    'sale_id' => $sale->sale_id,
                    'quantity' => (float) $sale->quantity,
                    'price' => (float) $sale->price,
                    'currency' => $sale->currency,
                    'created_at' => Carbon::parse($sale->created_at)->toIso8601String(),
                    'branch_name' => $sale->branch_name,
                    'user_name' => $sale->user_name,
                ])
                ->values()
                ->all();

            return [$productId => $sales];
        })->all();
    }

    public function edit(Quote $quote)
    {
        $quote->load('quoteProducts.media', 'quoteProducts.product.media');

        // Modificado: Igual que en create(), cargamos solo bases vendibles y sus variantes
        $catalogProducts = Product::whereNull('archived_at')
            ->where('is_sellable', true)
            ->whereNull('parent_id')
            ->select('id', 'name', 'code')
            ->with(['variants' => function($q) {
                $q->where('is_sellable', true)
                  ->whereNull('archived_at')
                  ->select('id', 'name', 'code', 'parent_id');
            }, 'variants.media'])
            ->get();

        $branches = Branch::select('id', 'name', 'status')->get();

        return Inertia::render('Quote/Edit', [
            'catalogProducts' => $catalogProducts,
            'branches' => $branches,
            'quote' => $quote,
        ]);
    }

    public function update(Request $request, Quote $quote)
    {
        $requiresTooling = collect($request->products)->contains(function ($product) {
            $isCustom = filter_var($product['is_custom'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $isRestock = filter_var($product['is_restock'] ?? false, FILTER_VALIDATE_BOOLEAN);
            
            // Requiere herramental si NO ES resurtido (primera venta) O si ES custom (nuevo fuera de catálogo)
            return !$isRestock || $isCustom;
        });

        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'receiver' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'currency' => 'required|string|max:3',
            'tooling_cost' => [
                $requiresTooling ? 'required' : 'nullable',
                function ($attribute, $value, $fail) use ($requiresTooling) {
                    if ($requiresTooling && $value !== null) {
                        $numericValue = (float) filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
                        if ($numericValue <= 0) {
                            $fail('El costo de herramental debe ser mayor a 0 debido a que hay productos nuevos o de primera venta (no resurtido).');
                        }
                    }
                }
            ],
            'freight_cost' => 'required_unless:freight_option,El cliente manda la guia,Client sends the shipping label,Por cuenta del cliente,Paid by the client|nullable|numeric|min:0',
            'freight_option' => 'required|string',
            'first_production_days' => 'required|string',
            'validity' => 'nullable|string|max:255',
            'has_early_payment_discount' => 'nullable|boolean',
            'early_payment_discount_amount' => ['exclude_unless:has_early_payment_discount,true', 'required', 'numeric', 'min:1', 'max:100'],
            'has_low_price' => 'nullable|boolean',
            'products' => 'required|array|min:1',
            'products.*.id' => 'nullable|exists:products,id',
            'products.*.is_custom' => 'required|boolean',
            'products.*.is_restock' => 'nullable|boolean',
            'products.*.custom_name' => 'nullable|string',
            'products.*.custom_cost' => 'nullable|numeric|min:0',
            'products.*.quantity' => 'required|numeric|min:0.01',
            'products.*.unit_price' => 'required|numeric|min:0',
            'products.*.has_low_price' => 'nullable|boolean',
            'products.*.low_price_reason' => 'nullable|string',
            'products.*.low_price_evidence' => 'nullable|file|image|max:4096',
        ]);

        $this->validateLowPriceEvidence($request, true);

        $newQuote = null;
        $requiresReauthorization = false;

        DB::transaction(function () use ($request, $quote, &$newQuote, &$requiresReauthorization) {
            
            $rootId = $quote->root_quote_id ?? $quote->id;
            $latestVersionNum = Quote::where('root_quote_id', $rootId)->max('version');

            // Si alguna versión anterior ya fue autorizada, la autorización es definitiva:
            // las nuevas versiones conservan al mismo autorizador y la misma fecha.
            $previousAuthorization = Quote::where('root_quote_id', $rootId)
                ->whereNotNull('authorized_at')
                ->orderByDesc('version')
                ->orderByDesc('id')
                ->first(['authorized_at', 'authorized_by_user_id']);

            Quote::where('root_quote_id', $rootId)->update(['is_active' => false]);

            $newQuote = $quote->replicate();

            $requiresReauthorization = $previousAuthorization === null;

            $newQuote->branch_id = $request->branch_id;
            $newQuote->receiver = $request->receiver;
            $newQuote->department = $request->department;
            $newQuote->currency = $request->currency;
            $newQuote->tooling_cost = $request->tooling_cost;
            $newQuote->is_tooling_cost_stroked = filter_var($request->is_tooling_cost_stroked, FILTER_VALIDATE_BOOLEAN);
            $newQuote->freight_cost = $request->freight_cost;
            $newQuote->is_freight_cost_stroked = filter_var($request->is_freight_cost_stroked, FILTER_VALIDATE_BOOLEAN);
            $newQuote->freight_option = $request->freight_option;
            $newQuote->first_production_days = $request->first_production_days;
            $newQuote->validity = $request->validity;
            $newQuote->notes = $request->notes;
            $newQuote->is_spanish_template = filter_var($request->is_spanish_template, FILTER_VALIDATE_BOOLEAN);
            $newQuote->show_breakdown = filter_var($request->show_breakdown, FILTER_VALIDATE_BOOLEAN);
            $newQuote->has_early_payment_discount = filter_var($request->has_early_payment_discount, FILTER_VALIDATE_BOOLEAN);
            $newQuote->early_payment_discount_amount = $request->early_payment_discount_amount ?? 0;
            
            $newQuote->has_low_price = filter_var($request->has_low_price, FILTER_VALIDATE_BOOLEAN);

            $newQuote->version = $latestVersionNum + 1;
            $newQuote->is_active = true;
            $newQuote->root_quote_id = $rootId;
            $newQuote->status = 'Esperando respuesta';
            $newQuote->sale_id = null;
            $newQuote->customer_responded_at = null;
            $newQuote->rejection_reason = null;
            $newQuote->created_at = now();

            // La edición solo invalida la autorización cuando la cotización nunca ha
            // sido autorizada; en caso contrario hereda la autorización original.
            if ($previousAuthorization) {
                $newQuote->authorized_at = $previousAuthorization->authorized_at;
                $newQuote->authorized_by_user_id = $previousAuthorization->authorized_by_user_id;
            } else {
                $newQuote->authorized_at = null;
                $newQuote->authorized_by_user_id = null;
            }

            $newQuote->save();

            foreach ($request->products as $product) {
                $isCustom = filter_var($product['is_custom'] ?? false, FILTER_VALIDATE_BOOLEAN);

                $quoteProduct = $newQuote->quoteProducts()->create([
                    'product_id' => $isCustom ? null : $product['id'],
                    'custom_name' => $isCustom ? ($product['custom_name'] ?? null) : null,
                    'custom_cost' => $isCustom ? ($product['custom_cost'] ?? 0) : null,
                    'custom_measure_unit' => $isCustom ? ($product['custom_measure_unit'] ?? null) : null,
                    'quantity' => $product['quantity'],
                    'unit_price' => $product['unit_price'],
                    'notes' => $product['notes'] ?? null,
                    'show_image' => filter_var($product['show_image'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'customization_details' => !empty($product['customization_details']) ? $product['customization_details'] : null,
                    'customer_approval_status' => 'Aprobado',
                    'has_low_price' => filter_var($product['has_low_price'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'low_price_reason' => $product['low_price_reason'] ?? null,
                    'is_restock' => $isCustom ? false : filter_var($product['is_restock'] ?? false, FILTER_VALIDATE_BOOLEAN), // Guardamos el estado asegurado
                ]);

                if ($isCustom) {
                    if (isset($product['image']) && $product['image'] instanceof \Illuminate\Http\UploadedFile) {
                        $quoteProduct->addMedia($product['image'])->toMediaCollection('custom_product_images');
                    } elseif (!empty($product['quote_product_id'])) {
                        $oldQp = QuoteProduct::find($product['quote_product_id']);
                        if ($oldQp && $oldQp->hasMedia('custom_product_images')) {
                            $oldQp->getFirstMedia('custom_product_images')->copy($quoteProduct, 'custom_product_images');
                        }
                    }
                }

                if (filter_var($product['has_low_price'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    if (isset($product['low_price_evidence']) && $product['low_price_evidence'] instanceof UploadedFile) {
                        $quoteProduct->addMedia($product['low_price_evidence'])->toMediaCollection('low_price_evidence');
                    } elseif (!empty($product['quote_product_id'])) {
                        $oldQp = QuoteProduct::find($product['quote_product_id']);
                        if ($oldQp && $oldQp->hasMedia('low_price_evidence')) {
                            $oldQp->getFirstMedia('low_price_evidence')->copy($quoteProduct, 'low_price_evidence');
                        }
                    }
                }
            }

            if ($newQuote && is_null($newQuote->authorized_at)) {
                $usersToNotify = User::permission('Autorizar ordenes de venta')->get();
                if ($usersToNotify->isNotEmpty()) {
                    Notification::send($usersToNotify, new NewQuoteForApprovalNotification($newQuote));
                }
            }
        });

        $successMessage = 'Cotización actualizada. Se ha creado la versión ' . $newQuote->version;

        if ($requiresReauthorization) {
            $successMessage .= ' y requiere autorización nuevamente.';
        }

        return Redirect::route('quotes.index')->with('success', $successMessage);
    }

    public function destroy(Quote $quote) { /* ... */ }

    /**
     * Garantiza que una familia de cotizaciones conserve una versión activa.
     * Se usa al eliminar versiones: el index y el buscador solo muestran la versión
     * activa, por lo que una familia sin ella quedaría "oculta" (solo accesible por URL).
     */
    private function ensureActiveVersionForFamily(?int $rootId): void
    {
        if (!$rootId) {
            return;
        }

        $family = Quote::where('root_quote_id', $rootId);

        if ((clone $family)->where('is_active', true)->exists()) {
            return;
        }

        $fallback = (clone $family)
            ->orderBy('version', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($fallback) {
            $fallback->update(['is_active' => true]);
        }
    }

    public function massiveDelete(Request $request)
    {
        $affectedUserIds = [];
        $affectedRootIds = [];

        foreach ($request->ids as $id) {
            $quote = Quote::find($id);
            if ($quote) {
                $affectedUserIds[] = $quote->user_id;
                $affectedRootIds[] = $quote->root_quote_id ?? $quote->id;
                $quote->delete();
            }
        }

        // Si se eliminó la versión activa, promovemos la última versión restante de la
        // familia para que la cotización siga visible (el index solo muestra la activa).
        foreach (array_unique($affectedRootIds) as $rootId) {
            $this->ensureActiveVersionForFamily($rootId);
        }

        $uniqueUserIds = array_unique($affectedUserIds);
        $threeDaysAgo = Carbon::now()->subDays(3);

        foreach ($uniqueUserIds as $userId) {
            $user = User::find($userId);
            if (!$user) continue;

            $remainingPendingQuotes = Quote::where('user_id', $user->id)
                ->where('status', 'Esperando respuesta')
                ->where('created_at', '<=', $threeDaysAgo)
                ->where('is_active', true)
                ->whereNotIn('user_id', [2, 3])
                ->get();

            if ($remainingPendingQuotes->isNotEmpty()) {
                $alertContent = [
                    'type' => 'pending_quotations',
                    'title' => 'Cotizaciones Pendientes',
                    'message' => 'Tienes ' . $remainingPendingQuotes->count() . ' cotización(es) sin respuesta por más de 3 días.',
                    'quote_ids' => $remainingPendingQuotes->pluck('id')->toArray(),
                ];
                $user->addActiveAlert('pending_quotations', $alertContent);
            } else {
                $user->removeActiveAlert('pending_quotations');
            }
        }
    }

    public function authorizeQuote(Quote $quote)
    {
        $fields = ['authorized_by_user_id', 'authorized_at'];
        $oldValues = $this->authorizationSnapshot($quote, $fields);

        // La auditoría automática se desactiva para registrar una única acción "authorized"
        Quote::withoutAuditing(function () use ($quote) {
            $quote->update([
                'authorized_by_user_id' => auth()->id(),
                'authorized_at' => now(),
            ]);
        });

        $this->recordAuthorizationAudit($quote, $oldValues, $this->authorizationSnapshot($quote, $fields));

        // Se notifica siempre al creador de la cotización, salvo que él mismo la autorice.
        $quote->loadMissing('user');

        if ($quote->user && (int) auth()->id() !== (int) $quote->user->id) {
            $quote_folio = 'COT-' . str_pad($quote->id, 4, "0", STR_PAD_LEFT);
            $quote->user->notify(new ApprovalQuoteNotification(
                'Cotización',
                $quote_folio,
                'quote',
                route('quotes.show', $quote->id)
            ));
        }

        return response()->json(['message' => 'Cotizacion autorizada', 'item' => $quote]);
    }

    public function clone(Quote $quote)
    {
        try {
            $originalQuote = Quote::with('quoteProducts')->findOrFail($quote->id);
            $newQuote = $originalQuote->replicate();

            $newQuote->status = 'Esperando respuesta';
            $newQuote->sale_id = null;
            $newQuote->authorized_at = null;
            $newQuote->authorized_by_user_id = null;
            $newQuote->customer_responded_at = null;
            $newQuote->rejection_reason = null;
            $newQuote->created_by_customer = false;
            $newQuote->user_id = auth()->id();
            // El clon es una cotización nueva e independiente: debe iniciar su propia
            // familia de versiones y quedar como versión activa para ser visible en el index.
            $newQuote->version = 1;
            $newQuote->is_active = true;
            $newQuote->save();

            $newQuote->root_quote_id = $newQuote->id;
            $newQuote->save();

            // CLONACIÓN MODIFICADA PARA SOPORTAR PRODUCTOS CUSTOM Y SUS IMÁGENES
            foreach ($originalQuote->quoteProducts as $qp) {
                $newQp = $newQuote->quoteProducts()->create([
                    'product_id' => $qp->product_id,
                    'custom_name' => $qp->custom_name,
                    'custom_cost' => $qp->custom_cost,
                    'custom_measure_unit' => $qp->custom_measure_unit,
                    'quantity' => $qp->quantity,
                    'unit_price' => $qp->unit_price,
                    'notes' => $qp->notes,
                    'show_image' => $qp->show_image,
                    'customization_details' => $qp->customization_details,
                    'customer_approval_status' => $qp->customer_approval_status,
                ]);

                // Clonar la imagen si el producto clonado la posee (Spatie Media Library)
                if ($qp->is_custom && $qp->hasMedia('custom_product_images')) {
                    $qp->getFirstMedia('custom_product_images')->copy($newQp, 'custom_product_images');
                }
            }

            $newQuote->load('user', 'branch');

            return response()->json([
                'message' => 'Cotización clonada exitosamente',
                'newItem' => $newQuote,
            ]);

        } catch (\Exception $e) {
            Log::error('Error al clonar la cotización: ' . $e->getMessage());
            return response()->json(['message' => 'Ocurrió un error al clonar la cotización. Por favor, inténtalo de nuevo.'], 500);
        }
    }

    public function getMatches(Request $request)
    {
        $query = $request->input('query');
        
        // Se agregaron exactamente las mismas relaciones y withCount que en el método index()
        $quotes = Quote::with(['branch:id,name,status', 'user:id,name', 'sale:id', 'authorizedBy:id,name', 'quoteProducts.product:id,name,cost', 'quoteProducts.media'])
            ->withCount('allVersions')
            ->where('is_active', true) // <-- Aseguramos que el resultado final SIEMPRE sea la versión activa
            ->latest()
            ->where(function ($q) use ($query) {
                // Mantenemos la búsqueda por ID directo (por si el query concuerda directamente con el ID de la activa o por registros viejos)
                $q->where('id', 'like', "%{$query}%")
                // LÍNEAS AGREGADAS: Buscamos cualquier versión inactiva que empate con la búsqueda, sacamos su "root_quote_id" 
                // y traemos la que coincida en la familia de versiones.
                ->orWhereIn('root_quote_id', function ($subQuery) use ($query) {
                    $subQuery->select('root_quote_id')
                        ->from('quotes')
                        ->where('id', 'like', "%{$query}%")
                        ->whereNotNull('root_quote_id');
                })
                ->orWhereHas('user', function ($parentQuery) use ($query) {
                    $parentQuery->where('name', 'like', "%{$query}%");
                })
                ->orWhereHas('branch', function ($userquery) use ($query) {
                    $userquery->where('name', 'like', "%{$query}%");
                });
            })
            ->get();

        // Buscar OV vinculadas a cualquier versión de la misma familia
        $rootIds = $quotes->pluck('root_quote_id')->unique()->filter();
        if ($rootIds->isNotEmpty()) {
            $familySales = Quote::whereIn('root_quote_id', $rootIds)
                ->whereNotNull('sale_id')
                ->select('root_quote_id', 'sale_id')
                ->orderBy('id', 'desc')
                ->get()
                ->keyBy('root_quote_id');

            $quotes->each(function ($quote) use ($familySales) {
                $familySale = $familySales->get($quote->root_quote_id);
                if (!$quote->sale_id && $familySale) {
                    $quote->sale_id = $familySale->sale_id;
                }
            });
        }

        return response()->json(['items' => $quotes], 200);
    }

    public function markEarlyPayment(Quote $quote) 
    {
        $quote->update(['early_paid_at' => now()]);
        return response()->json(['quote' => $quote]);
    }

    public function changeStatus(Quote $quote, Request $request)
    {
        $status = $request->input('new_status');
        $data = ['status' => $status];
        $rejection_reason = $request->input('rejection_reason');

        if ($status === 'Rechazada') {
            $data['rejection_reason'] = $rejection_reason;
            $data['customer_responded_at'] = now();
        }

        if ($status === 'Aceptada') {
            $data['customer_responded_at'] = now();
        }

        $quote->update($data);

        $user = $quote->user;
        $threeDaysAgo = Carbon::now()->subDays(3);
        $remainingPendingQuotes = Quote::where('user_id', $user->id)
            ->where('status', 'Esperando respuesta')
            ->where('is_active', true)
            ->where('created_at', '<=', $threeDaysAgo)
            ->get();

        if ($remainingPendingQuotes->isNotEmpty()) {
            $alertContent = [
                'type' => 'pending_quotations',
                'title' => 'Cotizaciones Pendientes',
                'message' => 'Tienes ' . $remainingPendingQuotes->count() . ' cotización(es) sin respuesta por más de 3 días.',
                'quote_ids' => $remainingPendingQuotes->pluck('id')->toArray(),
            ];
            $user->addActiveAlert('pending_quotations', $alertContent);
        } else {
            $user->removeActiveAlert('pending_quotations');
        }

        return response()->json(['message' => 'Estatus actualizado', 'quote' => $quote]);
    }

    public function fetchBranchQuotes(Branch $branch)
    {
        $quotes = Quote::with('user:id,name')->where('branch_id', $branch->id)
            ->latest()
            ->take(20)
            ->get(['id', 'user_id', 'authorized_at', 'sale_id', 'status', 'created_at', 'branch_id', 'currency', 'has_early_payment_discount', 'early_paid_at', 'customer_responded_at']);

        return response()->json($quotes);
    }

    public function getDetailsForSale(Quote $quote)
    {
        // Carga profunda usando las líneas de cotización independientes y sus relaciones
        $quote->load('branch', 'quoteProducts.media', 'quoteProducts.product.media');

        $approvedProducts = $quote->quoteProducts
            ->where('customer_approval_status', 'Aprobado')
            ->map(function ($qp) {
                // Usamos los Accessors creados en el modelo QuoteProduct (display_name, unit_cost, image_url, etc)
                return [
                    'id' => $qp->product_id ?? 'custom_' . $qp->id, // Pseudo ID para el frontend si es custom
                    'name' => $qp->display_name,
                    'code' => $qp->is_custom ? 'N/A' : $qp->product->code,
                    'cost' => $qp->unit_cost,
                    'quantity' => $qp->quantity,
                    'unit_price' => $qp->unit_price,
                    'customization_details' => $qp->customization_details,
                    'notes' => $qp->notes,
                    'image_url' => $qp->image_url, 
                ];
            });

        return response()->json([
            'branch_id' => $quote->branch_id,
            'contact_id' => $quote->branch->main_contact_id,
            'freight_option' => $quote->freight_option,
            'freight_cost' => $quote->freight_cost,
            'tooling_cost' => $quote->tooling_cost,
            'notes' => $quote->notes,
            'currency' => $quote->currency,
            'products' => $approvedProducts->values(),
        ]);
    }

    public function updateProductStatus(Request $request, QuoteProduct $quoteProduct)
    {
        $request->validate(['status' => 'required|in:Pendiente,Aprobado,Rechazado']);
        $quoteProduct->update(['customer_approval_status' => $request->status]);
        return response()->json(['message' => 'Estatus del producto actualizado con éxito.']);
    }

    /**
     * Actualiza el aviso de condiciones de pago visible al cliente en la cotización.
     * Valores permitidos: 'advance' (pago por anticipado), 'split_50_50' (50% anticipo / 50% contra entrega)
     * o NULL para no mostrar ningún aviso.
     */
    public function updatePaymentTermsNotice(Request $request, Quote $quote)
    {
        $validated = $request->validate([
            'payment_terms_notice' => 'nullable|in:advance,split_50_50',
        ]);

        $quote->update([
            'payment_terms_notice' => $validated['payment_terms_notice'] ?? null,
        ]);

        return response()->json([
            'message' => 'Aviso de condiciones de pago actualizado.',
            'payment_terms_notice' => $quote->payment_terms_notice,
        ]);
    }

    /**
     * Exige justificación y evidencia fotográfica cuando alguna partida tiene
     * el precio por debajo del mínimo permitido.
     */
    private function validateLowPriceEvidence(Request $request, bool $allowExisting): void
    {
        foreach ($request->input('products', []) as $index => $product) {
            if (! filter_var($product['has_low_price'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            if (blank($product['low_price_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    "products.{$index}.low_price_reason" => 'La justificación del precio bajo es obligatoria.',
                ]);
            }

            if ($request->hasFile("products.{$index}.low_price_evidence")) {
                continue;
            }

            if ($allowExisting && ! empty($product['quote_product_id'])) {
                $existing = QuoteProduct::find($product['quote_product_id']);

                if ($existing && $existing->hasMedia('low_price_evidence')) {
                    continue;
                }
            }

            throw ValidationException::withMessages([
                "products.{$index}.low_price_evidence" => 'Adjunta la evidencia fotográfica del precio bajo.',
            ]);
        }
    }
}