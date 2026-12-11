<?php

namespace App\Http\Controllers;

use App\Models\Production;
use App\Models\ProductionCost;
use App\Models\ProductionTask;
use App\Models\Sale;
use App\Models\SaleProduct;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Services\SaleTestigoService;
use App\Services\ShippingRateSuggestionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductionController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        // --- Vista para el Jefe de Producción (Optimizada con filtros) ---
        if ($user->hasRole('Jefe de producción') || $user->hasRole('Super Administrador') || $user->hasRole('Samuel') || $user->hasRole('Asistente de director')) {
            $selectedStatus = $request->input('status');
            $selectedOperatorId = $request->input('operator_id'); // Nuevo filtro
            $searchQuery = $request->input('search');

            // --- Consulta base: Obtenemos las Órdenes de Venta que tienen producción ---
            $query = Sale::query()
                ->whereHas('productions')
                ->select(['id', 'branch_id', 'authorized_at', 'type', 'status', 'is_high_priority', 'user_id', 'created_at', 'promise_date'])
                ->with([
                    'user:id,name,profile_photo_path',
                    'branch:id,name',
                    'productions.tasks:id,production_id,status,operator_id,started_at,finished_at,name,estimated_time_minutes',
                    'productions.tasks.operator:id,name,profile_photo_path',
                    'productions.saleProduct.product:id,name',
                    'saleProducts:id,sale_id,product_id,quantity_to_produce',
                    'saleProducts.product:id,name,code,measure_unit,parent_id',
                    'saleProducts.product.media',
                    'saleProducts.product.parent:id,name',
                    'saleProducts.product.components:id,name',
                    'saleProducts.product.components.media',
                    'saleProducts.product.parent.components:id,name',
                    'saleProducts.product.parent.components.media',
                    // Adeudos (piezas pendientes de rebajar) para el indicador del manager
                    'saleProducts.shortages' => function ($query) {
                        $query->pending()->with('product:id,name,code,measure_unit');
                    },
                ]);

            // --- Aplicar filtro por estatus general de producción ---
            if ($selectedStatus) {
                $query->where(function ($query) use ($selectedStatus) {
                    if ($selectedStatus === 'Sin material') {
                        $query->whereHas('productions', fn($q) => $q->where('status', 'Sin material'));
                    } elseif ($selectedStatus === 'Terminada') {
                        $query->whereDoesntHave('productions', fn($q) => $q->where('status', '!=', 'Terminada'))
                              ->whereHas('productions');
                    } elseif ($selectedStatus === 'En Proceso') {
                        $query->whereHas('productions', fn($q) => $q->where('status', 'En Proceso'))
                              ->whereDoesntHave('productions', fn($q) => $q->where('status', 'Sin material'));
                    } elseif ($selectedStatus === 'Pausada') {
                         $query->whereHas('productions', fn($q) => $q->where('status', 'Pausada'))
                               ->whereDoesntHave('productions', fn($q) => $q->whereIn('status', ['Sin material', 'En Proceso']));
                    } elseif ($selectedStatus === 'Pendiente') {
                         $query->whereDoesntHave('productions', fn($q) => $q->whereIn('status', ['Sin material', 'En Proceso', 'Pausada']))
                               ->whereHas('productions', fn($q) => $q->where('status', '!=', 'Terminada'));
                    }
                });
            }

            // --- Aplicar filtro por operador asignado a una tarea ---
            if ($selectedOperatorId) {
                $query->whereHas('productions.tasks', function ($q) use ($selectedOperatorId) {
                    $q->where('operator_id', $selectedOperatorId);
                });
            }

            // --- Aplicar filtro por búsqueda de folio (ID de venta) ---
            if ($searchQuery) {
                $query->where('id', 'like', "%{$searchQuery}%");
            }

            // --- Paginación ---
            $sales = $query->latest()->paginate(20)->withQueryString();

            // --- Obtener operadores para el dropdown del filtro ---
            $operators = User::where('is_active', true)
                ->role(['Auxiliar de producción', 'Jefe de producción', 'Samuel'])
                ->orderBy('name')
                ->get(['id', 'name']);

            return Inertia::render('Production/Index', [
                'viewType' => 'manager',
                'sales' => $sales,
                'operators' => $operators, // Enviamos los operadores a la vista
                'filters' => $request->only(['status', 'operator_id', 'search']), // Agregamos el nuevo filtro
            ]);
        }

        // --- Vista para el Auxiliar de producción ---
        if ($user->hasRole('Auxiliar de producción')) {
            // --- CARGA OPTIMIZADA ---
            // Solo se carga la información esencial para la vista de tarjetas.
            $myTasks = ProductionTask::where('operator_id', $user->id)
                ->with([
                    'production:id,sale_product_id,status,quantity_to_produce',
                    'production.tasks:id,production_id,status', // REQUERIDO para saber si es la última tarea
                    'production.saleProduct:id,sale_id,product_id,quantity_to_produce,quantity',
                    'production.saleProduct.product:id,name,parent_id', // REQUERIDO parent_id para herencia de componentes
                    'production.saleProduct.product.media',
                    'production.saleProduct.product.components:id,name', // REQUERIDO
                    'production.saleProduct.product.components.media', // REQUERIDO
                    'production.saleProduct.product.parent.components:id,name', // REQUERIDO
                    'production.saleProduct.product.parent.components.media', // REQUERIDO
                    'production.saleProduct.sale:id,branch_id,type,is_high_priority,promise_date',
                    'production.saleProduct.sale.branch:id,name',
                    'production.saleProduct.sale.saleProducts.product:id,name,measure_unit',
                    'production.saleProduct.sale.saleProducts.product.media',
                ])
                ->whereHas('production', function ($query) {
                    $query->whereNotIn('status', ['Terminada', 'Cancelada']);
                })
                ->orderBy('created_at', 'desc')
                ->paginate(15); 
                
            return Inertia::render('Production/Index', [
                'viewType' => 'operator',
                'tasks' => $myTasks,
            ]);
        }

        // Redirección por defecto
        return Inertia::render('404Error');
    }

    public function create()
    {
        // Obtener la lista de usuarios que son operadores
        $operators = User::where('is_active', true)->role(['Auxiliar de producción', 'Jefe de producción', 'Samuel'])->orderBy('name')->get();

        // Obtener la lista de procesos de producción predefinidos
        $productionCosts = ProductionCost::where('is_active', true)->orderBy('name')->get();

        // Obtener ventas autorizadas con paginación para carga progresiva.
        // Las órdenes de muestra/regalo se excluyen: no generan producción.
        $sales = Sale::whereIn('status', ['Autorizada', 'En Proceso'])
            ->where('type', '!=', 'muestra')
            ->with([
                'branch:id,name',
                'saleProducts' => function ($query) {
                    $query->whereDoesntHave('production')->with([
                        'product:id,name,code,archived_at,measure_unit', // Solo lo necesario para la tabla
                        'product.storages', // Stock del producto terminado
                        'product.media',
                        'product.components.media',
                        'product.components:id,name,measure_unit',
                        'product.components.storages' // Stock de los componentes
                    ]);
                }
            ])
            ->whereHas('saleProducts', function ($query) {
                $query->whereDoesntHave('production');
            })
            ->select(['id', 'branch_id', 'authorized_at', 'type', 'status', 'is_high_priority', ])
            ->latest()
            ->paginate(10); // Paginación

        return inertia('Production/Create', [
            'sales' => $sales,
            'operators' => $operators,
            'productionCosts' => $productionCosts, // Enviar los procesos a la vista
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'estimated_finish_dates' => 'nullable|array',
            'estimated_finish_dates.*' => 'nullable|date',
            'estimated_finish_notes' => 'nullable|array',
            'estimated_finish_notes.*' => 'nullable|string|max:255',
            'products_with_tasks' => 'required|array',
            'products_with_tasks.*.sale_product_id' => 'required|exists:sale_products,id',
            'products_with_tasks.*.tasks' => 'required|array|min:1',
            'products_with_tasks.*.tasks.*.operator_id' => 'required|exists:users,id',
            'products_with_tasks.*.tasks.*.name' => 'required|string|max:255',
            'products_with_tasks.*.tasks.*.estimated_time_minutes' => 'required|integer|min:1',
            'products_with_tasks.*.tasks.*.production_cost_id' => 'nullable|exists:production_costs,id',
        ]);

        // Cada folio de venta involucrado debe tener su propia fecha tentativa de término
        // o, si aún no hay fecha, una nota libre que la describa.
        $saleIds = SaleProduct::whereIn('id', collect($request->products_with_tasks)->pluck('sale_product_id'))
            ->pluck('sale_id')
            ->unique();

        $missingEstimatedFinish = $saleIds->contains(fn ($saleId) =>
            blank($request->input("estimated_finish_dates.{$saleId}"))
            && blank($request->input("estimated_finish_notes.{$saleId}"))
        );

        if ($missingEstimatedFinish) {
            throw ValidationException::withMessages([
                'estimated_finish_dates' => 'Debes asignar una fecha tentativa de término o una nota para cada folio de venta.',
            ]);
        }

        DB::transaction(function () use ($request) {
            $estimatedFinishDates = $request->input('estimated_finish_dates', []);
            $estimatedFinishNotes = $request->input('estimated_finish_notes', []);

            foreach ($request->products_with_tasks as $productData) {
                $saleProduct = \App\Models\SaleProduct::find($productData['sale_product_id']);

                $production = Production::create([
                    'sale_product_id' => $saleProduct->id,
                    'quantity_to_produce' => $saleProduct->quantity_to_produce,
                    'estimated_finish_at' => $estimatedFinishDates[$saleProduct->sale_id] ?? null,
                    'estimated_finish_note' => $estimatedFinishNotes[$saleProduct->sale_id] ?? null,
                    'status' => 'Pendiente',
                    'created_by_user_id' => auth()->id(),
                ]);

                foreach ($productData['tasks'] as $taskData) {
                    // Create the production task
                    $productionTask = ProductionTask::create([
                        'production_id' => $production->id,
                        'operator_id' => $taskData['operator_id'],
                        'name' => $taskData['name'],
                        'estimated_time_minutes' => $taskData['estimated_time_minutes'],
                    ]);

                    // --- NOTIFICATION LOGIC ---
                    // Find the assigned operator
                    $operator = User::find($taskData['operator_id']);

                    // Check if the operator exists and is not the person creating the task
                    // if ($operator && $operator->id !== auth()->id()) {
                        $production_folio = 'PROD-' . str_pad($production->id, 4, "0", STR_PAD_LEFT);
                        $sale = $production->saleProduct?->sale;
                        $sale_folio = $sale
                            ? 'OV/OS-' . str_pad($sale->id, 4, "0", STR_PAD_LEFT)
                            : null;

                        // Send the notification (enlaza al detalle de la producción)
                        $operator->notify(new TaskAssignedNotification(
                            'Nueva Tarea Asignada',
                            $production_folio,
                            'production_task',
                            $sale ? route('productions.show', $sale->id) : route('productions.index'),
                            $productionTask->name,
                            $sale_folio
                        ));
                    // }
                }

                $production->saleProduct->sale->updateStatus(); // <--- método para actualizar estatus de venta (agrega el estatus "En Producción))
            }
        });

        return redirect()->route('productions.index');
    }

    public function show(Sale $sale)
    {
        // Cargar la venta con todas las relaciones necesarias para la vista de producción.
        // Esto evita problemas de N+1 queries y optimiza el rendimiento.
        $sale->load([
            // Datos del cliente y la venta
            'branch:id,name,address,rfc,post_code,status',
            'contact:id,name,prefix',
            'contact.details',
            'user:id,name,profile_photo_path', // Usuario que creó la venta

            // Archivos de la orden (testigos de producción, facturas, OCE).
            'media',

            // Información de envío (paquetería, guía, fecha promesa)
            'shipments',

            // Productos de la venta
            'saleProducts.product:id,name,code,measure_unit,parent_id', // Asegúrate de traer 'parent_id'
            'saleProducts.product.media',
            'saleProducts.product.components.media', 
            'saleProducts.product.parent.components.media', // <--- ESTO ES VITAL

            // Adeudos (piezas pendientes de rebajar) de cada producto de la venta:
            // sirven para mostrar qué componente tuvo faltante y cuántas piezas se deben.
            // También se incluyen los adeudos cubiertos por sustitución para dejar el
            // registro del producto original y el sustituto.
            'saleProducts.shortages' => function ($query) {
                $query->where(function ($q) {
                    $q->where('quantity_pending', '>', 0)
                        ->orWhereNotNull('substituted_at');
                })->with([
                    'product:id,name,code,measure_unit',
                    'product.media',
                    'substituteProduct:id,name,code,measure_unit',
                    'substituteProduct.media',
                ]);
            },

            // Productos de la venta
            // 'saleProducts.product:id,name,code,measure_unit,archived_at,currency,large,height,width,diameter,caracteristics', 
            // 'saleProducts.product.media', 

            // Producciones relacionadas a través de los productos de la venta
            'productions' => function ($query) {
                $query->with([
                    'tasks:id,production_id,operator_id,name,status,started_at,finished_at,estimated_time_minutes',
                    // Tareas de cada producción y el operador asignado
                    'tasks.operator:id,name,profile_photo_path',
                    // Logs de cada producción y el usuario que los generó
                    'logs.user:id,name,profile_photo_path',
                    // Producto asociado a la producción para tener referencia
                    'saleProduct.product:id,name,code,measure_unit,archived_at,currency,large,height,width,diameter,caracteristics'
                ])->orderBy('created_at'); // Ordenar producciones
            }
        ]);

        // return $sale;
        // Retornar la vista de Inertia, pasando el objeto 'sale' con todos los datos.
        return Inertia::render('Production/Show', [
            'sale' => $sale,
            'suggestedShippingRates' => (new ShippingRateSuggestionService())->forSale($sale),
        ]);
    }

    /**
     * Sube (o reemplaza) el testigo de producción de una categoría:
     * producto terminado, producto empacado con caja abierta o folio de producción.
     */
    public function storeTestigo(Request $request, Sale $sale, SaleTestigoService $testigos)
    {
        abort_unless(
            $this->canManageTestigos($sale, Auth::user()),
            403,
            'No tienes permiso para subir testigos de producción de esta orden.'
        );

        $validated = $request->validate([
            'testigo_type' => ['required', Rule::in(array_keys(SaleTestigoService::COLLECTIONS))],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $testigos->store($sale, $validated['testigo_type'], $request->file('image'), Auth::user());

        return back()->with('success', 'Testigo de producción guardado correctamente.');
    }

    /**
     * Elimina un testigo de producción de la orden.
     */
    public function destroyTestigo(Sale $sale, int $media, SaleTestigoService $testigos)
    {
        abort_unless(
            $this->canManageTestigos($sale, Auth::user()),
            403,
            'No tienes permiso para eliminar testigos de producción de esta orden.'
        );

        $testigos->destroy($sale, $media);

        return back()->with('success', 'Testigo de producción eliminado correctamente.');
    }

    /**
     * Producción (jefe/administración) y operadores asignados a la orden pueden
     * subir los testigos desde los detalles de producción.
     */
    private function canManageTestigos(Sale $sale, ?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Jefe de producción', 'Super Administrador', 'Samuel', 'Asistente de director'])) {
            return true;
        }

        if ($user->permissions->contains('name', 'Editar ordenes de produccion')) {
            return true;
        }

        return $sale->productions()
            ->whereHas('tasks', fn ($query) => $query->where('operator_id', $user->id))
            ->exists();
    }

    public function edit(Sale $production)
    {
        // $production en realidad es el modelo Sale (por el ID de la ruta)
        $production->load([
            'branch:id,name',
            'saleProducts' => function ($query) {
                $query->with([
                    'product:id,name,code,archived_at,measure_unit',
                    'product.storages',
                    'product.media',
                    'product.components.media',
                    'product.components:id,name,measure_unit',
                    'product.components.storages',
                    'production.tasks' // Cargamos las órdenes de producción y sus tareas actuales
                ]);
            }
        ]);

        $operators = User::where('is_active', true)->role(['Auxiliar de producción', 'Jefe de producción', 'Samuel'])->orderBy('name')->get();
        $productionCosts = ProductionCost::where('is_active', true)->orderBy('name')->get();

        return inertia('Production/Edit', [
            'sale' => $production,
            'operators' => $operators,
            'productionCosts' => $productionCosts,
        ]);
    }

    public function update(Request $request, Sale $production)
    {
        // Validación del formulario
        $request->validate([
            'estimated_finish_at' => 'nullable|date',
            'estimated_finish_note' => 'nullable|string|max:255',
            'products_with_tasks' => 'required|array',
            'products_with_tasks.*.sale_product_id' => 'required|exists:sale_products,id',
            'products_with_tasks.*.tasks' => 'nullable|array',
            'products_with_tasks.*.tasks.*.id' => 'nullable|exists:production_tasks,id',
            'products_with_tasks.*.tasks.*.operator_id' => 'required|exists:users,id',
            'products_with_tasks.*.tasks.*.name' => 'required|string|max:255',
            'products_with_tasks.*.tasks.*.estimated_time_minutes' => 'required|numeric|min:1',
        ]);

        DB::transaction(function () use ($request, $production) {
            foreach ($request->products_with_tasks as $productData) {
                $saleProduct = SaleProduct::find($productData['sale_product_id']);

                // Si mandan un array vacío de tareas, y existía una orden, la eliminamos
                if (empty($productData['tasks'])) {
                    if ($saleProduct->production) {
                        $saleProduct->production->tasks()->delete();
                        $saleProduct->production->delete();
                    }
                    continue;
                }

                // Buscar la producción o crearla si es un producto nuevo agregado a la venta
                $productionModel = Production::firstOrCreate(
                    ['sale_product_id' => $saleProduct->id],
                    [
                        'quantity_to_produce' => $saleProduct->quantity_to_produce,
                        'status' => 'Pendiente',
                        'created_by_user_id' => auth()->id(),
                    ]
                );

                // Actualizar cantidad a producir por si cambió recientemente en la orden de venta
                $productionModel->update([
                    'quantity_to_produce' => $saleProduct->quantity_to_produce,
                ]);

                // Recopilamos los IDs de las tareas que nos mandó el Frontend
                $submittedTaskIds = collect($productData['tasks'])->pluck('id')->filter()->toArray();

                // Eliminamos las tareas que NO vienen en el request (Solo las pendientes para evitar problemas de historia)
                $productionModel->tasks()
                    ->whereNotIn('id', $submittedTaskIds)
                    ->where('status', 'Pendiente')
                    ->delete();

                foreach ($productData['tasks'] as $taskData) {
                    if (isset($taskData['id'])) {
                        // Actualizar tarea existente
                        $task = ProductionTask::find($taskData['id']);
                        if ($task) {
                            $task->update([
                                'operator_id' => $taskData['operator_id'],
                                'name' => $taskData['name'],
                                'estimated_time_minutes' => $taskData['estimated_time_minutes'],
                            ]);
                        }
                    } else {
                        // Crear nueva tarea
                        $newTask = ProductionTask::create([
                            'production_id' => $productionModel->id,
                            'operator_id' => $taskData['operator_id'],
                            'name' => $taskData['name'],
                            'estimated_time_minutes' => $taskData['estimated_time_minutes'],
                        ]);
                        
                        $operator = User::find($taskData['operator_id']);
                        if ($operator) {
                            $production_folio = 'PROD-' . str_pad($productionModel->id, 4, "0", STR_PAD_LEFT);
                            $sale = $productionModel->saleProduct?->sale;
                            $sale_folio = $sale
                                ? 'OV/OS-' . str_pad($sale->id, 4, "0", STR_PAD_LEFT)
                                : null;

                            $operator->notify(new TaskAssignedNotification(
                                'Nueva Tarea Asignada',
                                $production_folio,
                                'production_task',
                                $sale ? route('productions.show', $sale->id) : route('productions.index'),
                                $newTask->name,
                                $sale_folio
                            ));
                        }
                    }
                }
                
                // Reevaluar estado de la producción
                $productionModel->updateStatusFromTasks();
            }

            // La fecha tentativa y su nota aplican a todas las producciones de la venta.
            if ($request->has('estimated_finish_at') || $request->has('estimated_finish_note')) {
                Production::whereIn('sale_product_id', $production->saleProducts()->pluck('id'))
                    ->update([
                        'estimated_finish_at' => $request->input('estimated_finish_at') ?: null,
                        'estimated_finish_note' => $request->input('estimated_finish_note') ?: null,
                    ]);
            }

            // Actualizar estado general de la venta
            $production->updateStatus();
        });

        return redirect()->route('productions.index');
    }

    /**
     * Permite al Jefe de Producción ajustar la fecha tentativa de término
     * (o su nota libre) de todas las producciones de una venta.
     */
    public function updateEstimatedFinish(Request $request, Sale $sale)
    {
        abort_unless(
            auth()->user()?->hasRole(['Jefe de producción', 'Super Administrador', 'Samuel']),
            403
        );

        $data = $request->validate([
            'estimated_finish_at' => 'nullable|date',
            'estimated_finish_note' => 'nullable|string|max:255',
        ]);

        Production::whereIn('sale_product_id', $sale->saleProducts()->pluck('id'))
            ->update([
                'estimated_finish_at' => $data['estimated_finish_at'] ?? null,
                'estimated_finish_note' => $data['estimated_finish_note'] ?? null,
            ]);

        return back();
    }

    /*
     HICE UNA MARIGUANADA: EN LA VISTA DE PRODUCCION INDEX SE AGRUPAN LAS PRODUCCIONES POR VENTA, POR LO TANTO SE MANDA EL ID DE LA VENTA
     AL METODO DESTROY, POR ESO CAMBIE EL NOMBRE DEL PARÁMETRO, PORQUE CON $SALE NO AGARRABA LA INYECCION DEL MODELO.

     ¡¡¡¡TODO LO QUE DIGA $production en realidad es $sale!!!!
    */ 
    public function destroy(Sale $production)
    {
        // 1. Obtenemos los IDs de todos los 'sale_products' que pertenecen a esa venta.
        //    (Asegúrate que la relación en tu modelo Sale se llame 'saleProducts')
        $saleProductIds = $production->saleProducts()->pluck('id');

        // 2. Borramos todos los registros de la tabla 'productions' que coincidan con esos IDs.
        //    Esto eliminará la producción original y todas sus "hermanas" de la misma venta.
        if ($saleProductIds->isNotEmpty()) {
            Production::whereIn('sale_product_id', $saleProductIds)->delete();
        }

        // 3. Finalmente, actualizamos el estado general de la venta.
        $production->updateStatus();
    }

    public function updateStatus(Request $request, Production $production)
    {
        $request->validate([
            'status' => 'required|string|in:Pendiente,En Proceso,Pausada,Terminada',
        ]);

        $production->update(['status' => $request->status]);
        $production->saleProduct->sale->updateStatus(); // <--- método para actualizar estatus de venta

        return back();
    }

    /**
     * Muestra una vista para imprimir la orden de producción de una venta.
     *
     * @param Sale $sale
     * @return \Inertia\Response
     */
    public function print(Sale $sale)
    {
        $sale->load([
            'user:id,name',
            'branch:id,name,parent_branch_id',
            'branch.parent:id,name',
            'productions.saleProduct.product.media',
            'productions.tasks.operator:id,name',
            // --- Relaciones agregadas para cargar la info de las Parcialidades ---
            'saleProducts.product:id,name,code,measure_unit',
            'saleProducts.product.media',
            'shipments.shipmentProducts'
        ]);

        return Inertia::render('Production/Print', [
            'sale' => $sale
        ]);
    }
}
