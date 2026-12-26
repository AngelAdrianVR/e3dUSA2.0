<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Shipment;
use App\Models\SaleProduct;
use App\Models\SampleTracking;
use App\Models\ShipmentProduct;
use App\Models\ShipmentShippingEvent;
use App\Models\User;
use App\Services\ShippingBoardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Carbon\Carbon;

class ShipmentController extends Controller
{
    public function index(Request $request)
    {
        // Obtenemos los filtros de la solicitud, con valores por defecto
        $statusFilter = $request->input('status', 'Todos');
        $partialsFilter = $request->input('partials', 'Todas');

        // Iniciamos la consulta base
        $query = Sale::has('shipments');

        // Aplicar filtro por Estatus del envío
        if ($statusFilter !== 'Todos') {
            $query->whereHas('shipments', function ($q) use ($statusFilter) {
                $q->where('status', $statusFilter);
            });
        }

        // Aplicar filtro por Parcialidades (Cantidad de envíos)
        if ($partialsFilter === 'Una parcialidad') {
            $query->has('shipments', '=', 1);
        } elseif ($partialsFilter === 'Varias parcialidades') {
            $query->has('shipments', '>', 1);
        }

        // Eager-loading para optimizar consultas y evitar el problema N+1.
        $salesWithShipments = $query
            ->with([
                'shipments', 
                'branch:id,name',
            ]) // Carga las relaciones de envíos y sucursal (cliente)
            // 'type' es necesario para mostrar el folio OM- en las órdenes de muestra/regalo.
            ->select(['id', 'branch_id', 'status', 'promise_date', 'freight_cost', 'type'])
            ->latest() // Ordena por los más recientes
            ->paginate(20) // Pagina los resultados
            ->withQueryString(); // Mantiene los parámetros de la URL en la paginación

        // Renderiza la vista de Inertia, pasando los datos y los filtros actuales
        return Inertia::render('Shipment/Index', [
            'tab' => 'envios',
            'sales' => $salesWithShipments,
            'embarques' => null,
            'filters' => [
                'status' => $statusFilter,
                'partials' => $partialsFilter,
            ]
        ]);
    }

    public function embarques(Request $request, ShippingBoardService $board)
    {
        $pending = $board->pendingShipments();
        $history = $board->sentShipments();

        // El usuario de soporte (id 1) y los usuarios inactivos no participan en
        // las estadísticas, el ranking ni el filtro de vendedores.
        $excludedSellerIds = User::query()
            ->where(fn ($query) => $query->where('id', 1)->orWhere('is_active', false))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $eligiblePending = $pending
            ->reject(fn ($item) => in_array((int) ($item['seller_id'] ?? 0), $excludedSellerIds, true))
            ->values();

        $eligibleHistory = $history
            ->reject(fn ($item) => in_array((int) ($item['seller_id'] ?? 0), $excludedSellerIds, true))
            ->values();

        // Un solo filtro de vendedor controla las dos columnas (registros y estadísticas).
        $defaultSellerId = $request->user()?->id;
        $pendingSellerId = $request->has('seller_id')
            ? $request->input('seller_id')
            : $defaultSellerId;
        if ($pendingSellerId === null || $pendingSellerId === '') {
            $pendingSellerId = 'all';
        }
        if ($pendingSellerId !== 'all' && is_numeric($pendingSellerId)) {
            $pendingSellerId = (int) $pendingSellerId;
        }
        if ($pendingSellerId !== 'all' && in_array((int) $pendingSellerId, $excludedSellerIds, true)) {
            $pendingSellerId = 'all';
        }

        $pendingFilters = [
            'search' => (string) $request->input('search', ''),
            'seller_id' => $pendingSellerId,
            'semaforo' => $request->input('semaforo', 'todos'),
            'committed' => $request->input('committed', 'todos'),
            'oc_wait' => $request->boolean('oc_wait'),
        ];

        $historyFilters = [
            'search' => (string) $request->input('history_search', ''),
            'seller_id' => $pendingSellerId === 'all' ? null : $pendingSellerId,
            'compliance' => $request->input('history_compliance', 'todos'),
            'from' => $request->input('history_from'),
            'to' => $request->input('history_to'),
        ];

        $filteredPending = $board->filterPending($pending, $pendingFilters);
        $filteredHistory = $board->filterHistory($history, $historyFilters);

        $statsPending = $eligiblePending;
        $statsHistory = $eligibleHistory;
        if ($pendingSellerId !== 'all') {
            $statsPending = $eligiblePending
                ->filter(fn ($item) => (string) ($item['seller_id'] ?? '') === (string) $pendingSellerId)
                ->values();
            $statsHistory = $eligibleHistory
                ->filter(fn ($item) => (string) ($item['seller_id'] ?? '') === (string) $pendingSellerId)
                ->values();
        }

        $indicators = $board->indicators($statsPending, $statsHistory);
        $delayRanking = $board->sellerDelayRanking($eligiblePending, $eligibleHistory);

        $sellers = $eligiblePending->concat($eligibleHistory)
            ->map(fn ($item) => [
                'id' => $item['seller_id'],
                'name' => $item['seller_name'],
            ])
            ->filter(fn ($seller) => $seller['id'])
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->all();

        // Conserva la opción del usuario logueado aunque aún no tenga envíos.
        $currentUser = $request->user();
        if ($currentUser
            && !in_array((int) $currentUser->id, $excludedSellerIds, true)
            && !collect($sellers)->contains(fn ($seller) => (int) $seller['id'] === (int) $currentUser->id)) {
            $sellers[] = ['id' => $currentUser->id, 'name' => $currentUser->name];
            usort($sellers, fn ($a, $b) => strcmp($a['name'], $b['name']));
        }

        $user = $request->user();
        $canSend = $this->userHasPermission($user, 'Marcar parcialidades como enviadas');
        $canManage = $canSend
            || $this->userHasPermission($user, 'Editar información de envío')
            || $this->userHasPermission($user, 'Editar ordenes de venta');

        return Inertia::render('Shipment/Index', [
            'tab' => 'embarques',
            'sales' => null,
            'filters' => [
                'status' => 'Todos',
                'partials' => 'Todas',
            ],
            'embarques' => [
                'pending' => $board->paginate($filteredPending, (int) $request->input('page', 1), 15),
                'history' => $board->paginate($filteredHistory, (int) $request->input('history_page', 1), 15),
                'indicators' => $indicators,
                'delay_ranking_by_seller' => $delayRanking,
                'sellers' => $sellers,
                'filters' => $pendingFilters,
                'history_filters' => $historyFilters,
                'permissions' => [
                    'send' => $canSend,
                    'manage' => $canManage,
                ],
            ],
        ]);
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        // Validación de la solicitud para la nueva parcialidad
        $validated = $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'promise_date' => 'required|date',
            'shipping_company' => 'nullable|string|max:255',
            'tracking_guide' => 'nullable|string|max:255',
            'products' => 'required|array|min:1',
            'products.*.sale_product_id' => 'required|exists:sale_products,id',
            'products.*.quantity' => 'required|integer|min:1',
        ]);

        try {
            DB::transaction(function () use ($validated) {
                $sale = Sale::findOrFail($validated['sale_id']);

                // 1. Crear el nuevo registro del envío (Parcialidad)
                $newShipment = $sale->shipments()->create([
                    'status' => 'Pendiente',
                    'promise_date' => $validated['promise_date'],
                    'shipping_company' => $validated['shipping_company'] ?? null,
                    'tracking_guide' => $validated['tracking_guide'] ?? null,
                ]);

                // 2. Procesar y reasignar cada producto
                foreach ($validated['products'] as $prod) {
                    $saleProductId = $prod['sale_product_id'];
                    $qtyNeeded = $prod['quantity'];

                    $saleProduct = SaleProduct::findOrFail($saleProductId);
                    $totalInSale = $saleProduct->quantity;

                    // Cuánto de este producto está asignado en TODOS los envíos de la orden actualmente
                    $totalAssigned = ShipmentProduct::whereHas('shipment', function ($q) use ($sale) {
                        $q->where('sale_id', $sale->id);
                    })->where('sale_product_id', $saleProductId)->sum('quantity');

                    // Calculamos si hay productos "libres" sin asignar a ninguna parcialidad
                    $unassigned = max(0, $totalInSale - $totalAssigned);
                    $shortage = $qtyNeeded - $unassigned;

                    // Si solicitamos más de lo libre, robamos de los envíos PENDIENTES o AUTORIZADOS
                    if ($shortage > 0) {
                        $pendingShipmentProducts = ShipmentProduct::whereHas('shipment', function ($q) use ($sale) {
                            $q->where('sale_id', $sale->id)->whereIn('status', ['Pendiente', 'Autorizado']);
                        })->where('sale_product_id', $saleProductId)->orderBy('id', 'asc')->get();

                        foreach ($pendingShipmentProducts as $psp) {
                            if ($shortage <= 0) break;

                            $deduct = min($psp->quantity, $shortage);
                            $psp->quantity -= $deduct;
                            
                            if ($psp->quantity <= 0) {
                                $psp->delete(); // Si le quitamos todo, borramos el registro pivote
                            } else {
                                $psp->save(); // Si le quitamos una parte, guardamos la resta
                            }
                            
                            $shortage -= $deduct;
                        }

                        // Medida de seguridad en caso de desbordamiento
                        if ($shortage > 0) {
                            throw new \Exception("No hay suficiente cantidad en envíos pendientes para reasignar el producto a esta parcialidad.");
                        }
                    }

                    // 3. Asignar los productos definitivos a la nueva parcialidad
                    $newShipment->shipmentProducts()->create([
                        'sale_product_id' => $saleProductId,
                        'quantity' => $qtyNeeded,
                    ]);
                }

                // 4. Limpieza: si algún envío pendiente anterior se quedó sin NINGÚN producto, lo eliminamos.
                $emptyShipments = $sale->shipments()->whereIn('status', ['Pendiente', 'Autorizado'])->doesntHave('shipmentProducts')->get();
                foreach ($emptyShipments as $es) {
                    $es->delete();
                }

                // Actualizar estatus de la venta
                $sale->loadMissing(['productions', 'saleProducts']);
                $sale->updateStatus();
                $sale->registerShippingEntries();
            });

            return back()->with('success', 'Nueva parcialidad agregada y productos redistribuidos exitosamente.');

        } catch (\Exception $e) {
            return back()->withErrors(['message' => $e->getMessage()]);
        }
    }

    public function show(Sale $sale)
    {
        $sale->load([
            'branch:id,name,rfc,address,post_code,status', 
            'contact:id,name,prefix',
            'contact.details', 
            'user:id,name', 
            // Se usa en la etiqueta de envío para mostrar el folio de factura de la venta.
            'invoices:id,sale_id,folio',
            // Datos del checklist del proceso (autorización, testigos, facturación y producción).
            'media',
            'invoiceDocuments',
            'productions.tasks',
            'shipments' => function ($query) {
                $query->with([
                    'shipmentProducts.saleProduct.product:id,name,code,measure_unit,product_type,archived_at',
                    'shipmentProducts.saleProduct.product.media',
                    'shipmentProducts.saleProduct.product.storages', 
                    'media',
                ])->oldest(); 
            }
        ]);

        return Inertia::render('Shipment/Show', [
            'sale' => $sale,
            // El estatus mostrado en las órdenes de muestra/regalo proviene del seguimiento de muestra.
            'linkedSampleTracking' => $sale->type === 'muestra'
                ? SampleTracking::where('sale_id', $sale->id)->select('id', 'status', 'will_be_returned')->first()
                : null,
        ]);
    }

    public function edit(Shipment $shipment)
    {
        //
    }

    public function update(Request $request, Shipment $shipment)
    {
        // Validación solo de los datos generales del envío (ya no modificamos productos aquí)
        $request->validate([
            'notes' => 'nullable|string|max:1000',
            'sent_by' => 'required|string|max:255',
            'sent_at' => 'required|date',
        ]);

        if ($shipment->sale && trim((string) $shipment->sale->status) !== 'Preparando Envío') {
            return back()->withErrors([
                'message' => 'El envío solo puede marcarse como enviado cuando la orden está en estado Preparando Envío.',
            ]);
        }

        $this->markShipmentAsSent($shipment, [
            'sent_at' => Carbon::parse($request->sent_at),
            'notes' => $request->notes,
            'sent_by' => $request->sent_by,
            'sent_registered_by' => $request->user()?->name,
        ]);

        return redirect()->back()->with('success', 'El envío ha sido marcado como "Enviado" correctamente.');
    }

    public function sendFromEmbarques(Request $request, Shipment $shipment)
    {
        $user = $request->user();
        abort_unless(
            $this->userHasPermission($user, 'Marcar parcialidades como enviadas'),
            403,
            'No tienes permiso para confirmar salidas de embarques.'
        );

        if ($shipment->status === 'Enviado') {
            return back()->withErrors(['message' => 'Este envío ya fue marcado como enviado.']);
        }

        $validated = $request->validate([
            'sent_at' => ['nullable', 'date'],
            'sent_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $sentAt = !empty($validated['sent_at']) ? Carbon::parse($validated['sent_at']) : now();

        $this->markShipmentAsSent($shipment, [
            'sent_at' => $sentAt,
            'notes' => $validated['notes'] ?? $shipment->notes,
            'sent_by' => $validated['sent_by'] ?? $user->name,
            'sent_registered_by' => $user->name,
        ]);

        return back()->with('success', 'Salida física confirmada. El paquete se movió al histórico de embarques.');
    }

    private function markShipmentAsSent(Shipment $shipment, array $data): void
    {
        DB::transaction(function () use ($shipment, $data) {
            $sentAt = isset($data['sent_at']) ? Carbon::parse($data['sent_at']) : now();
            $registeredBy = $data['sent_registered_by'] ?? optional(auth()->user())->name;

            $updates = [
                'status' => 'Enviado',
                'sent_at' => $sentAt,
                'notes' => $data['notes'] ?? $shipment->notes,
                'sent_by' => $data['sent_by'] ?? $shipment->sent_by,
                'sent_registered_by' => $registeredBy,
            ];

            if ($shipment->oc_wait_started_at && !$shipment->oc_wait_ended_at) {
                $updates['oc_wait_ended_at'] = $sentAt;
                $updates['oc_wait_ended_by'] = $registeredBy;
            }

            $shipment->update($updates);

            ShipmentShippingEvent::create([
                'shipment_id' => $shipment->id,
                'type' => 'salida',
                'event_at' => $sentAt,
                'user_id' => auth()->id(),
                'user_name' => $registeredBy ?? $data['sent_by'] ?? null,
                'description' => 'Salida física confirmada desde embarques.',
            ]);

            foreach ($shipment->shipmentProducts as $shipmentProduct) {
                if ($shipmentProduct->quantity <= 0) {
                    $shipmentProduct->delete();
                }
            }

            $sale = $shipment->sale;

            if ($shipment->shipmentProducts()->count() === 0) {
                $shipment->delete();
            }

            if ($sale) {
                $sale->load('shipments');
                $sale->updateStatus();

                if ($sale->type === 'muestra'
                    && $sale->shipments()->where('status', 'Enviado')->exists()
                    && !$sale->shipments()->where('status', '!=', 'Enviado')->exists()) {
                    SampleTracking::where('sale_id', $sale->id)
                        ->where('status', '!=', 'Completado')
                        ->update([
                            'status' => 'Completado',
                            'completed_at' => now(),
                        ]);
                }
            }
        });
    }

    public function startOcWait(Request $request, Shipment $shipment)
    {
        $this->ensureCanManageEmbarques($request);

        if ($shipment->status === 'Enviado') {
            return back()->withErrors(['message' => 'Un envío ya enviado no puede quedar en espera de OC.']);
        }

        if ($shipment->isWaitingOc()) {
            return back()->withErrors(['message' => 'El envío ya se encuentra en espera de OC.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'evidence_files' => ['nullable', 'array', 'max:3'],
            'evidence_files.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        DB::transaction(function () use ($request, $shipment, $validated) {
            $now = now();
            $userName = $request->user()?->name;

            $shipment->update([
                'oc_wait_started_at' => $now,
                'oc_wait_ended_at' => null,
                'oc_wait_reason' => $validated['reason'],
                'oc_wait_started_by' => $userName,
                'oc_wait_ended_by' => null,
            ]);

            if ($request->hasFile('evidence_files')) {
                $properties = [
                    'uploaded_by_id' => $request->user()?->id,
                    'uploaded_by_name' => $userName,
                ];

                foreach ($request->file('evidence_files') as $file) {
                    $shipment->addMedia($file)
                        ->withCustomProperties($properties)
                        ->toMediaCollection('shipment-oc-wait-evidence');
                }
            }

            ShipmentShippingEvent::create([
                'shipment_id' => $shipment->id,
                'type' => 'espera_oc_inicio',
                'event_at' => $now,
                'user_id' => $request->user()?->id,
                'user_name' => $userName,
                'description' => 'En espera de OC: ' . $validated['reason'],
            ]);
        });

        return back()->with('success', 'El paquete quedó identificado como "En espera de OC".');
    }

    public function endOcWait(Request $request, Shipment $shipment)
    {
        $this->ensureCanManageEmbarques($request);

        if (!$shipment->isWaitingOc()) {
            return back()->withErrors(['message' => 'El envío no se encuentra en espera de OC.']);
        }

        $now = now();
        $userName = $request->user()?->name;

        DB::transaction(function () use ($request, $shipment, $now, $userName) {
            $shipment->update([
                'oc_wait_ended_at' => $now,
                'oc_wait_ended_by' => $userName,
            ]);

            ShipmentShippingEvent::create([
                'shipment_id' => $shipment->id,
                'type' => 'espera_oc_fin',
                'event_at' => $now,
                'user_id' => $request->user()?->id,
                'user_name' => $userName,
                'description' => 'OC recibida; se reanuda el seguimiento comercial.',
            ]);
        });

        return back()->with('success', 'OC recibida. Se reanuda el seguimiento comercial del paquete.');
    }

    public function updatePromiseDate(Request $request, Shipment $shipment)
    {
        $this->ensureCanManageEmbarques($request);

        $validated = $request->validate([
            'promise_date' => ['required', 'date'],
        ]);

        $newDate = Carbon::parse($validated['promise_date'])->toDateString();
        $previousDate = $shipment->promise_date
            ? Carbon::parse($shipment->promise_date)->toDateString()
            : null;

        if ($previousDate === $newDate) {
            return back()->with('success', 'La fecha tentativa de entrega no cambió.');
        }

        $shipment->update(['promise_date' => $newDate]);

        $sale = $shipment->sale;
        if ($sale) {
            $firstShipment = $sale->shipments()->orderBy('id')->first();
            if ($firstShipment && (int) $firstShipment->id === (int) $shipment->id) {
                $sale->update(['promise_date' => $newDate]);
            }
        }

        ShipmentShippingEvent::create([
            'shipment_id' => $shipment->id,
            'type' => 'fecha_tentativa',
            'event_at' => now(),
            'user_id' => $request->user()?->id,
            'user_name' => $request->user()?->name,
            'description' => "Fecha tentativa de entrega actualizada de {$previousDate} a {$newDate}.",
            'metadata' => [
                'previous_date' => $previousDate,
                'new_date' => $newDate,
            ],
        ]);

        return back()->with('success', 'Fecha tentativa de entrega actualizada; el cambio quedó en el histórico.');
    }

    private function ensureCanManageEmbarques(Request $request): void
    {
        $user = $request->user();
        $allowed = $this->userHasPermission($user, 'Editar información de envío')
            || $this->userHasPermission($user, 'Marcar parcialidades como enviadas')
            || $this->userHasPermission($user, 'Editar ordenes de venta');

        abort_unless($allowed, 403, 'No tienes permiso para gestionar embarques.');
    }

    private function userHasPermission($user, string $permission): bool
    {
        if (!$user) {
            return false;
        }

        return $user->getAllPermissions()->pluck('name')->contains($permission);
    }

    public function destroy(Shipment $shipment)
    {
        if ($shipment->status === 'Enviado') {
            return back()->withErrors(['message' => 'No puedes eliminar un envío que ya fue entregado a la paquetería.']);
        }

        $sale = $shipment->sale;

        DB::transaction(function () use ($shipment) {
            $shipment->delete(); // Elimina el envío y en cascada a sus shipment_products
        });

        // Actualizar estatus de la venta para saber en qué etapa se quedó
        $sale->updateStatus();

        return back()->with('success', 'Parcialidad eliminada correctamente y productos regresados a la orden general.');
    }

    /**
     * Actualiza la cantidad individual de un producto dentro de una parcialidad
     * Ruta: PUT /shipments/products/{shipmentProduct}/quantity
     */
    public function updateProductQuantity(Request $request, $shipmentProductId)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:500', // Nueva validación para la razón
        ]);

        try {
            DB::transaction(function () use ($request, $shipmentProductId) {
                // Cargamos la relación completa para tener el contexto de la orden
                $shipmentProduct = ShipmentProduct::with(['shipment.sale', 'saleProduct'])->findOrFail($shipmentProductId);
                
                if ($shipmentProduct->shipment->status === 'Enviado') {
                    throw new \Exception('No se puede modificar la cantidad de un producto en un envío que ya fue entregado.');
                }

                $saleProduct = $shipmentProduct->saleProduct;
                $sale = $shipmentProduct->shipment->sale;

                // Calcular cuánto está asignado de este producto en OTRAS parcialidades
                $totalAssignedElsewhere = ShipmentProduct::whereHas('shipment', function ($q) use ($sale) {
                    $q->where('sale_id', $sale->id);
                })->where('sale_product_id', $saleProduct->id)
                  ->where('id', '!=', $shipmentProduct->id)
                  ->sum('quantity');

                // Si original_quantity es null, significa que es la primera vez que se altera
                $originalQty = $shipmentProduct->original_quantity ?? $shipmentProduct->quantity;

                // Lo máximo que puede tener esta parcialidad es (Total de la orden) - (Asignado en otras parcialidades)
                $maxAllowed = $saleProduct->quantity - $totalAssignedElsewhere;

                if ($request->quantity > $maxAllowed) {
                    throw new \Exception("La cantidad máxima que puedes asignar a esta parcialidad es de {$maxAllowed} pzas (el resto ya está programado en otros envíos).");
                }

                // Lógica de registro si envían menos de lo programado inicialmente
                if ($request->quantity < $originalQty) {
                    if (empty($request->reason)) {
                        throw new \Exception("Es obligatorio especificar una razón al programar menos piezas de las originales ({$originalQty}).");
                    }
                    $shipmentProduct->update([
                        'quantity' => $request->quantity,
                        'original_quantity' => $originalQty,
                        'less_sent_reason' => $request->reason
                    ]);
                } else {
                    // Si regresan la cantidad al total original o lo superan (porque reasignaron de otra parcialidad)
                    $shipmentProduct->update([
                        'quantity' => $request->quantity,
                        'original_quantity' => null,
                        'less_sent_reason' => null
                    ]);
                }
            });

            return back()->with('success', 'Cantidad de la parcialidad actualizada correctamente.');

        } catch (\Exception $e) {
            return back()->withErrors(['message' => $e->getMessage()]);
        }
    }

    public function getMatches(Request $request)
    {
        $query = $request->input('query');
        $statusFilter = $request->input('status', 'Todos');
        $partialsFilter = $request->input('partials', 'Todas');

        $salesQuery = Sale::has('shipments');

        // Aplicar filtro por Estatus
        if ($statusFilter !== 'Todos') {
            $salesQuery->whereHas('shipments', function($q) use ($statusFilter) {
                $q->where('status', $statusFilter);
            });
        }

        // Aplicar filtro por Parcialidades
        if ($partialsFilter === 'Una parcialidad') {
            $salesQuery->has('shipments', '=', 1);
        } elseif ($partialsFilter === 'Varias parcialidades') {
            $salesQuery->has('shipments', '>', 1);
        }

        // Búsqueda por texto
        if (!empty($query)) {
            $salesQuery->where(function ($q) use ($query) {
                $q->where('id', 'like', "%{$query}%")
                ->orWhereHas('shipments', function ($parentQuery) use ($query) {
                    $parentQuery->where('status', 'like', "%{$query}%");
                })
                ->orWhereHas('branch', function ($userquery) use ($query) {
                    $userquery->where('name', 'like', "%{$query}%");
                });
            });
        }

        // Realiza la búsqueda
        $sales = $salesQuery
            ->with(['shipments', 'branch:id,name'])
            ->latest()
            // 'type' es necesario para mostrar el folio OM- en las órdenes de muestra/regalo.
            ->select(['id', 'branch_id', 'status', 'promise_date', 'freight_cost', 'type'])
            ->get();

        return response()->json(['items' => $sales], 200);
    }

    /**
     * Actualiza la guía de rastreo y paquetería de un envío.
     * Ruta sugerida: PUT /shipments/{shipment}/tracking
     */
    public function updateTracking(Request $request, Shipment $shipment)
    {
        $validated = $request->validate([
            'shipping_company' => 'required|string|max:255',
            'tracking_guide' => 'required|string|max:255',
            'promise_date' => 'nullable|date',
        ]);

        $shipment->update($validated);

        return back()->with('success', 'Información de rastreo actualizada correctamente.');
    }

    /**
     * Sube archivos de evidencia al envío.
     * Ruta sugerida: POST /shipments/{shipment}/evidence
     */
    public function storeEvidence(Request $request, Shipment $shipment)
    {
        $request->validate([
            'evidence_files.*' => 'required|file|mimes:jpg,jpeg,png,pdf,webp|max:5120', // Máx 5MB por archivo
            'evidence_type' => 'nullable|in:shipment,received',
        ]);

        // 'shipment' = salida de la mercancía; 'received' = evidencia de recibido por el cliente.
        $collection = $request->input('evidence_type') === 'received'
            ? 'shipment-received-evidence'
            : 'shipment-evidence';

        $uploaderProperties = [
            'uploaded_by_id' => $request->user()?->id,
            'uploaded_by_name' => $request->user()?->name,
        ];

        if ($request->hasFile('evidence_files')) {
            foreach ($request->file('evidence_files') as $file) {
                $shipment->addMedia($file)
                    ->withCustomProperties($uploaderProperties)
                    ->toMediaCollection($collection);
            }
        }

        return back()->with('success', 'Evidencias subidas correctamente.');
    }

    /**
     * Actualiza la fecha de envío antes de ser marcado como completado.
     * Nueva función para que Producción asigne la fecha.
     */
    public function updateDate(Request $request, Shipment $shipment)
    {
        $request->validate([
            'sent_at' => 'required|date',
        ]);

        $shipment->update([
            'sent_at' => Carbon::parse($request->sent_at),
        ]);

        return back()->with('success', 'Fecha de envío registrada correctamente.');
    }

    /**
     * Actualiza o crea las notas de un envío (incluso si ya fue completado).
     * Nueva función para la visualización de Cobranza.
     */
    public function updateNotes(Request $request, Shipment $shipment)
    {
        $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);

        $shipment->update([
            'notes' => $request->notes,
        ]);

        return back()->with('success', 'Notas del envío actualizadas exitosamente.');
    }
}
