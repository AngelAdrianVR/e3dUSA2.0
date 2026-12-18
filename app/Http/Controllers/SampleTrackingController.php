<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\NewProductProposal;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SampleTracking;
use App\Notifications\SampleAuthorizedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Models\Contact; // Importar el modelo Contact
use App\Notifications\NewSampleTrackingNotification;
use App\Services\MuestraProductService;
use App\Traits\RecordsAuthorizationAudit;
use Illuminate\Support\Facades\Notification as FacadesNotification;

class SampleTrackingController extends Controller
{
    use RecordsAuthorizationAudit;

    public function index(Request $request)
    {
        $user = auth()->user();

        // Por defecto el toggle "Mías/Todas" inicia en "Todas" solo para Super
        // Administradores; para el resto inicia en "Mías". Un valor explícito en
        // la URL (view=all|mias) siempre tiene prioridad.
        $defaultView = $user->hasRole('Super Administrador') ? 'all' : 'mias';
        $view = $request->query('view', $defaultView);

        // El parámetro 'mias' fuerza a mostrar solo las del usuario.
        $showAll = $view !== 'mias' && $user->hasPermissionTo('Ver todas las muestras');
        $filterPendingAuth = $request->query('filter') === 'pending_authorization'; // Pendiente por autorizar

        $query = SampleTracking::query();

        if (!$showAll) {
            $query->where('requester_user_id', $user->id);
        }

        // Filtro: Pendiente por autorizar
        if ($filterPendingAuth) {
            $query->whereNull('authorized_at');
        }

        $sampleTrackings = $query->with(['branch:id,name', 'contact:id,name', 'requester:id,name', 'authorizer:id,name', 'sale:id', 'items.itemable'])
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(function ($sampleTracking) {
                // Productos nuevos que todavía no están en la categoría "Muestras y regalos"
                $sampleTracking->pending_proposals = $this->pendingProposalsList($sampleTracking);
                return $sampleTracking;
            });

        return Inertia::render('SampleTracking/Index', [
            'sampleTrackings' => $sampleTrackings,
            'filters' => [
                'view' => $view,
                'filter' => $request->query('filter'),
            ],
        ]);
    }

    public function create()
    {
        // Pasa los datos necesarios para los selectores del formulario
        $branches = Branch::with(['contacts:id,name,contactable_id,contactable_type'])->get(['id', 'name']);
        $products = Product::where('product_type', 'Producto')->whereNull('archived_at')->get(['id', 'name']); 

        return Inertia::render('SampleTracking/Create', compact('branches', 'products'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'branch_id' => 'required|exists:branches,id',
            'contact_id' => [
                'required',
                'exists:contacts,id',
                function ($attribute, $value, $fail) use ($request) {
                    $contact = Contact::find($value);
                    if (!$contact || $contact->contactable_id != $request->branch_id || $contact->contactable_type !== Branch::class) {
                        $fail('El contacto seleccionado no pertenece al cliente/prospecto seleccionado.');
                    }
                },
            ],
            'will_be_returned' => 'required|boolean',
            'expected_devolution_date' => 'nullable|required_if:will_be_returned,true|date|after_or_equal:today',
            'comments' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.type' => ['required', Rule::in(['catalog', 'new'])],
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.itemable_id' => 'nullable|required_if:items.*.type,catalog|exists:products,id',
            'items.*.name' => 'nullable|required_if:items.*.type,new|string|max:255',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.notes' => 'nullable|string|max:1000',
            'items.*.media' => 'nullable|array|max:2',
            'items.*.media.*' => 'image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);
        
        try {
            DB::transaction(function () use ($validated, $request) {
                $sampleTracking = SampleTracking::create([
                    'name' => $validated['name'],
                    'branch_id' => $validated['branch_id'],
                    'contact_id' => $validated['contact_id'],
                    'requester_user_id' => auth()->id(),
                    'will_be_returned' => $validated['will_be_returned'],
                    'expected_devolution_date' => $validated['expected_devolution_date'] ?? null,
                    'comments' => $validated['comments'] ?? null,
                    'status' => 'Pendiente',
                ]);
    
                foreach ($validated['items'] as $index => $itemData) {
                    $itemable = null;

                    if ($itemData['type'] === 'new') {
                        $itemable = NewProductProposal::create([
                            'name' => $itemData['name'],
                            'description' => $itemData['description'] ?? null,
                            'status' => 'Propuesta',
                        ]);

                        if ($request->hasFile("items.{$index}.media")) {
                            foreach ($request->file("items.{$index}.media") as $file) {
                                $itemable->addMedia($file)->toMediaCollection('images');
                            }
                        }
                    } else if ($itemData['type'] === 'catalog') {
                        $itemable = Product::find($itemData['itemable_id']);
                    }

                    if ($itemable) {
                        $sampleTracking->items()->create([
                            'itemable_id' => $itemable->id,
                            'itemable_type' => get_class($itemable),
                            'quantity' => $itemData['quantity'],
                            'notes' => $itemData['notes'] ?? null,
                        ]);
                    }
                }

                if ($sampleTracking) {
                    $usersToNotify = User::role('Super Administrador')->get();
                    
                    if ($usersToNotify->isNotEmpty()) {
                        FacadesNotification::send($usersToNotify, new NewSampleTrackingNotification($sampleTracking));
                    }
                }
            });

        } catch (\Exception $e) {
            return back()->withErrors('Ocurrió un error inesperado al guardar la solicitud: ' . $e->getMessage());
        }

        return to_route('sample-trackings.index')->with('success.flash', 'Solicitud de muestra creada correctamente');
    }

    public function show(SampleTracking $sampleTracking)
    {
        // 1. Cargamos 'items.itemable.media' para optimizar la consulta y traer las imagenes
        $sampleTracking->load(['branch', 'contact.details', 'requester', 'sale:id', 'items.itemable.media']);

        $sampleTracking->items->each(function ($item) {
            $imageUrl = null;
            
            // Verificamos si existe el itemable y si tiene el trait de media library o método getFirstMediaUrl
            if ($item->itemable && method_exists($item->itemable, 'getFirstMediaUrl')) {
                // Obtenemos la URL directamente. Si no hay imagen, devolverá string vacío o null.
                // Usamos 'images' ya que vimos en el store que ahí se guardan.
                $imageUrl = $item->itemable->getFirstMediaUrl('images');
            }

            $item->image_url = $imageUrl;
        });

        return Inertia::render('SampleTracking/Show', [
            'sampleTracking' => $sampleTracking,
        ]);
    }

    public function edit(SampleTracking $sampleTracking)
    {
        if ($this->isLockedForEditing($sampleTracking)) {
            return redirect()->route('sample-trackings.show', $sampleTracking)
                ->with('error.flash', 'No se puede editar una solicitud que ya ha sido autorizada.');
        }

        $sampleTracking->load('items.itemable');

        // --- CORREGIDO: Cargar contactos con la relación polimórfica ---
        $branches = Branch::with(['contacts:id,name,contactable_id,contactable_type'])->get(['id', 'name']);
        $products = Product::where('product_type', 'Producto')->whereNull('archived_at')->get(['id', 'name']);

        return Inertia::render('SampleTracking/Edit', compact('sampleTracking', 'branches', 'products'));
    }

    public function update(Request $request, SampleTracking $sampleTracking)
    {
        if ($this->isLockedForEditing($sampleTracking)) {
             return redirect()->route('sample-trackings.show', $sampleTracking)
                ->with('error.flash', 'No se puede editar una solicitud que ya ha sido autorizada.');
        }

        $validated = $request->validate([
            'name' => 'required|string',
            'branch_id' => 'required|exists:branches,id',
            'contact_id' => [
                'required',
                'exists:contacts,id',
                function ($attribute, $value, $fail) use ($request) {
                    $contact = Contact::find($value);
                    if (!$contact || $contact->contactable_id != $request->branch_id || $contact->contactable_type !== Branch::class) {
                        $fail('El contacto seleccionado no pertenece al cliente/prospecto seleccionado.');
                    }
                },
            ],
            'will_be_returned' => 'required|boolean',
            'expected_devolution_date' => 'nullable|required_if:will_be_returned,true|date|after_or_equal:today',
            'comments' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.type' => ['required', Rule::in(['catalog', 'new'])],
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.itemable_id' => 'nullable|required_if:items.*.type,catalog|exists:products,id',
            'items.*.name' => 'nullable|required_if:items.*.type,new|string|max:255',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.notes' => 'nullable|string|max:1000',
            'items.*.media' => 'nullable|array|max:2',
            'items.*.media.*' => 'image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        try {
            DB::transaction(function () use ($validated, $request, $sampleTracking) {
                $sampleTracking->update([
                    'name' => $validated['name'],
                    'branch_id' => $validated['branch_id'],
                    'contact_id' => $validated['contact_id'],
                    'will_be_returned' => $validated['will_be_returned'],
                    'expected_devolution_date' => $validated['expected_devolution_date'] ?? null,
                    'comments' => $validated['comments'] ?? null,
                ]);

                $sampleTracking->items()->delete();
    
                foreach ($validated['items'] as $index => $itemData) {
                    $itemable = null;

                    if ($itemData['type'] === 'new') {
                        $itemable = NewProductProposal::create([
                            'name' => $itemData['name'],
                            'description' => $itemData['description'] ?? null,
                            'status' => 'Propuesta',
                        ]);

                        if ($request->hasFile("items.{$index}.media")) {
                            foreach ($request->file("items.{$index}.media") as $file) {
                                $itemable->addMedia($file)->toMediaCollection('images');
                            }
                        }
                    } else if ($itemData['type'] === 'catalog') {
                        $itemable = Product::find($itemData['itemable_id']);
                    }

                    if ($itemable) {
                        $sampleTracking->items()->create([
                            'itemable_id' => $itemable->id,
                            'itemable_type' => get_class($itemable),
                            'quantity' => $itemData['quantity'],
                            'notes' => $itemData['notes'] ?? null,
                        ]);
                    }
                }

                // Al guardar la edición el candado vuelve a aplicarse.
                if ($sampleTracking->edition_unlocked_at) {
                    $sampleTracking->update(['edition_unlocked_at' => null]);
                }
            });
        } catch (\Exception $e) {
            return back()->withErrors('Ocurrió un error inesperado al actualizar la solicitud: ' . $e->getMessage());
        }

        return to_route('sample-trackings.show', $sampleTracking)->with('success.flash', 'Solicitud de muestra actualizada correctamente');
    }

    /**
     * Quita el candado de edición de un seguimiento con Orden de Venta vinculada:
     * elimina la OV vinculada (revirtiendo el stock de muestra) y habilita la
     * edición del seguimiento. Después de actualizarlo se debe crear de nuevo la OV.
     */
    public function releaseLock(Request $request, SampleTracking $sampleTracking, MuestraProductService $muestraProductService)
    {
        $permissionName = 'Liberar edición de seguimientos de muestra';
        $user = $request->user();
        $permissionExists = \Spatie\Permission\Models\Permission::where('name', $permissionName)->exists();

        abort_unless(
            $user && $permissionExists && $user->hasPermissionTo($permissionName),
            403,
            'No tienes permiso para liberar la edición de seguimientos de muestra.'
        );

        if (! $sampleTracking->sale_id) {
            return back()->withErrors('Este seguimiento de muestra no tiene una Orden de Venta vinculada.');
        }

        try {
            DB::transaction(function () use ($sampleTracking, $muestraProductService) {
                $sale = Sale::find($sampleTracking->sale_id);

                if ($sale) {
                    if ($sale->type === 'muestra') {
                        $muestraProductService->revertSaleStock($sale);
                    }

                    $sale->delete();
                }

                $sampleTracking->update([
                    'sale_id' => null,
                    'edition_unlocked_at' => now(),
                ]);
            });
        } catch (\Exception $e) {
            Log::error("Error al quitar el candado del seguimiento de muestra #{$sampleTracking->id}: " . $e->getMessage());

            return back()->withErrors('Ocurrió un error al quitar el candado: ' . $e->getMessage());
        }

        Log::info("Candado de edición liberado en el seguimiento de muestra #{$sampleTracking->id} por el usuario " . $user->id);

        return back()->with(
            'success.flash',
            'Se quitó el candado y se eliminó la Orden de Venta vinculada. Después de actualizar el seguimiento de muestra deberás crear de nuevo la OV.'
        );
    }

    private function isLockedForEditing(SampleTracking $sampleTracking): bool
    {
        return $sampleTracking->authorized_at && ! $sampleTracking->edition_unlocked_at;
    }

    public function destroy(SampleTracking $sampleTracking)
    {
        $sampleTracking->delete();
    }

    public function massiveDelete(Request $request)
    {
        foreach ($request->ids as $id) {
            $sampleTracking = SampleTracking::find($id);
            $sampleTracking?->delete();
        }
    }

    public function getMatches(Request $request)
    {
        $query = $request->input('query');

        $sampleTracking = SampleTracking::with(['branch:id,name', 'contact:id,name', 'requester:id,name', 'authorizer:id,name', 'sale:id', 'items.itemable'])
            ->latest()
            ->where(function ($q) use ($query) {
                $q->where('id', 'like', "%{$query}%")
                ->orWhere('name', 'like', "%{$query}%")
                ->orWhere('status', 'like', "%{$query}%")
                ->orWhereHas('requester', function ($parentQuery) use ($query) {
                    $parentQuery->where('name', 'like', "%{$query}%");
                })
                ->orWhereHas('branch', function ($userquery) use ($query) {
                    $userquery->where('name', 'like', "%{$query}%");
                });
            })
            ->get();

        // Productos nuevos que todavía no están en la categoría "Muestras y regalos"
        $sampleTracking->each(function ($item) {
            $item->pending_proposals = $this->pendingProposalsList($item);
        });

        return response()->json(['items' => $sampleTracking], 200);
    }

    public function authorizeSample(SampleTracking $sampleTracking)
    {
        $fields = ['status', 'authorized_by_user_id', 'authorized_at'];
        $oldValues = $this->authorizationSnapshot($sampleTracking, $fields);

        // Se desactiva la auditoría automática del update para registrar una única acción "authorized"
        SampleTracking::withoutAuditing(function () use ($sampleTracking) {
            $sampleTracking->update([
                'authorized_by_user_id' => auth()->id(),
                'authorized_at' => now(),
                'status' => 'Autorizado',
            ]);
        });

        // Se registra la autorización como una acción propia en el historial de acciones
        $this->recordAuthorizationAudit($sampleTracking, $oldValues, $this->authorizationSnapshot($sampleTracking, $fields));

        $sampleTracking->load(['requester', 'authorizer:id,name']);

        $sampleTracking_folio = 'MUE-' . str_pad($sampleTracking->id, 4, "0", STR_PAD_LEFT);
        
        if ($sampleTracking->requester) {
            $sampleTracking->requester->notify(new \App\Notifications\SampleAuthorizedNotification(
                'Seguimiento autorizado',
                $sampleTracking_folio,
                route('sample-trackings.show', $sampleTracking->id)
            ));
        }

        return response()->json(['message' => 'Seguimiento de muestra autorizado', 'item' => $sampleTracking]);
    }

    public function updateStatus(Request $request, SampleTracking $sampleTracking)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['Aprobado', 'Enviado', 'Devuelto', 'Completado', 'Rechazado', 'Modificación'])],
            'comments' => 'nullable|string|max:1000',
        ]);

        $status = $validated['status'];
        
        $columnMap = [
            'Enviado' => 'sent_at',
            'Devuelto' => 'returned_at',
            'Completado' => 'completed_at',
            'Rechazado' => 'denied_at',
            'Aprobado' => 'approved_at',
        ];

        $sampleTracking->status = $status;
        
        if (isset($validated['comments'])) {
            $sampleTracking->comments = $validated['comments'];
        }
        
        if (array_key_exists($status, $columnMap)) {
            $column = $columnMap[$status];
            if ($column) {
                $sampleTracking->$column = now();
            }
        }

        $sampleTracking->save();
        
        return back()->with('success.flash', 'Estatus actualizado correctamente.');
    }

    /**
     * Prepara la Orden de Venta de muestra/regalo del seguimiento:
     * registra automáticamente los productos nuevos (NewProductProposal) como productos
     * de la categoría "Muestras y regalos" para que puedan agregarse a la orden sin problema.
     *
     * Con 'redirect_source' = 'show' regresa al detalle del seguimiento; de lo contrario
     * redirige al formulario de creación de la Orden de Venta prellenado.
     */
    public function prepareSale(Request $request, SampleTracking $sampleTracking, MuestraProductService $muestraProductService)
    {
        // Un seguimiento de muestra solo puede tener UNA Orden de Venta vinculada.
        // (con redirect_source = 'show' solo se registran productos, no se crea la OV)
        if ($request->input('redirect_source') !== 'show' && $sampleTracking->sale_id) {
            return back()->withErrors('Este seguimiento de muestra ya tiene una Orden de Venta vinculada; no se puede crear otra.');
        }

        // La Orden de Venta solo puede crearse cuando el seguimiento ya fue autorizado.
        // (registrar los productos como "Muestras y regalos" sí está permitido antes)
        if ($request->input('redirect_source') !== 'show' && !$sampleTracking->authorized_at) {
            return back()->withErrors('Autoriza el seguimiento de muestra antes de crear su Orden de Venta.');
        }

        // Stock actual capturado por el usuario para los productos nuevos que se registran
        $validated = $request->validate([
            'stocks' => 'nullable|array',
            'stocks.*.new_product_proposal_id' => 'required_with:stocks|exists:new_product_proposals,id',
            'stocks.*.stock' => 'nullable|numeric|min:0',
        ]);

        $stocksByProposal = collect($validated['stocks'] ?? [])
            ->filter(fn ($row) => !empty($row['new_product_proposal_id']))
            ->mapWithKeys(fn ($row) => [$row['new_product_proposal_id'] => (float) ($row['stock'] ?? 0)]);

        $sampleTracking->load('items.itemable');

        try {
            DB::transaction(function () use ($sampleTracking, $muestraProductService, $stocksByProposal) {
                foreach ($sampleTracking->items as $item) {
                    if ($item->itemable_type !== NewProductProposal::class) {
                        continue;
                    }

                    $proposal = $item->itemable;

                    // Solo se registran las propuestas que aún no tienen producto en catálogo.
                    if ($proposal && !$proposal->product_id) {
                        $muestraProductService->createFromProposal($proposal, $stocksByProposal->get($proposal->id, 0));
                    }
                }
            });
        } catch (\Exception $e) {
            return back()->withErrors('Ocurrió un error al registrar los productos de la muestra: ' . $e->getMessage());
        }

        if ($request->input('redirect_source') === 'show') {
            return redirect()->route('sample-trackings.show', $sampleTracking->id)
                ->with('success.flash', 'Productos nuevos registrados como "Muestras y regalos".');
        }

        return redirect()->route('sales.create', ['sample_tracking_id' => $sampleTracking->id]);
    }

    /**
     * Productos nuevos (propuestas) del seguimiento que aún no están registrados
     * en la categoría "Muestras y regalos".
     */
    private function pendingProposalsList(SampleTracking $sampleTracking): array
    {
        return $sampleTracking->items
            ->filter(function ($item) {
                return $item->itemable_type === NewProductProposal::class
                    && $item->itemable
                    && !$item->itemable->product_id;
            })
            ->map(function ($item) {
                return [
                    'id' => $item->itemable_id,
                    'name' => $item->itemable->name,
                    'quantity' => $item->quantity,
                ];
            })
            ->values()
            ->all();
    }
}
