<?php

namespace App\Http\Controllers;

use App\Models\InvoiceCancellationRequest;
use App\Models\Sale;
use App\Models\SaleInvoiceDocument;
use App\Notifications\SaleBillingUpdateNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class BillingDashboardController extends Controller
{
    public function index(Request $request)
    {
        // Definir el ID mínimo a mostrar para filtrar las OV viejas
        $minSaleId = 4000;

        // Extraer el mes y año del request (formato YYYY-MM) o usar el actual por defecto
        $monthYear = $request->input('month_year');
        if ($monthYear) {
            $parts = explode('-', $monthYear);
            $year = $parts[0] ?? now()->year;
            $month = $parts[1] ?? now()->month;
        } else {
            $year = now()->year;
            $month = now()->month;
            // Formateamos para devolverlo a la vista
            $monthYear = $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT);
        }

        // 1. Lógica de KPIs actualizada a los nuevos requerimientos y filtrada por el mes/año seleccionado
        $kpis = [
            // Pendiente Pre-factura: No tiene folio de pre-factura NI timbrado
            'total_pending_pre_invoice' => Sale::where('id', '>=', $minSaleId)
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->whereNull('pre_invoice_folio')
                ->whereNull('stamped_invoice_folio')
                ->whereNotIn('status', ['Pendiente', 'Cancelada']) // Solo órdenes autorizadas / en proceso
                ->count(),

            // Pendiente Timbrado: Tiene pre-factura, NO tiene timbrado y su estatus indica que ya se produjo/envió
            'total_pending_stamping'    => Sale::where('id', '>=', $minSaleId)
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->whereNotNull('pre_invoice_folio')
                ->whereNull('stamped_invoice_folio')
                ->whereIn('status', ['En Producción', 'Preparando Envío', 'Enviada'])
                ->count(),

            // Timbradas en el mes seleccionado
            'total_stamped_month'       => Sale::where('id', '>=', $minSaleId)
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->whereNotNull('stamped_invoice_folio')
                ->where('status', '!=', 'Pendiente')
                ->count(),
        ];

        // Relaciones requeridas por el modal de detalles (archivos, productos y cliente).
        $modalRelations = [
            'contact', 'user', 'branch.parent', 'branch.media', 'media', 'invoiceDocuments',
            'saleProducts.product.media', 'saleProducts.product.parent.media', 'quote',
            'cancellationRequests.media',
        ];

        // 2. Query Principal para la tabla (también filtrada por mes/año).
        // Solo se muestran órdenes autorizadas (o que ya avanzaron); nunca las "Pendiente".
        $query = Sale::where('id', '>=', $minSaleId)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->where('status', '!=', 'Pendiente')
            ->with($modalRelations);

        // Filtro: Estado de Facturación
        if ($request->filled('billing_status')) {
            $query->where('billing_status', $request->billing_status);
        }

        // Filtro: Búsqueda (ID, RFC, Nombre de Sucursal, Razon Social)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Buscar por ID de OV
                $q->where('id', 'like', "%{$search}%")
                  // O buscar dentro de la sucursal (Nombre, RFC o Razón Social)
                  ->orWhereHas('branch', function ($qBranch) use ($search) {
                      $qBranch->where('name', 'like', "%{$search}%")
                              ->orWhere('rfc', 'like', "%{$search}%")
                              ->orWhere('business_name', 'like', "%{$search}%");
                  })
                  // O buscar dentro de la sucursal matriz (Nombre, RFC o Razón Social)
                  ->orWhereHas('branch.parent', function ($qParent) use ($search) {
                      $qParent->where('name', 'like', "%{$search}%")
                              ->orWhere('rfc', 'like', "%{$search}%")
                              ->orWhere('business_name', 'like', "%{$search}%");
                  });
            });
        }

        // Filtro: Clic desde los KPIs
        if ($request->filled('kpi_filter')) {
            switch ($request->kpi_filter) {
                case 'pending_pre_invoice':
                    $query->whereNull('pre_invoice_folio')->whereNull('stamped_invoice_folio')->whereNotIn('status', ['Pendiente', 'Cancelada']);
                    break;
                case 'pending_stamping':
                    $query->whereNotNull('pre_invoice_folio')
                          ->whereNull('stamped_invoice_folio')
                          ->whereIn('status', ['En Producción', 'Preparando Envío', 'Enviada']);
                    break;
                case 'stamped_month':
                    $query->whereNotNull('stamped_invoice_folio');
                    break;
            }
        }

        $salesForBilling = $query->latest()->paginate(15)->withQueryString();

        // Documentos de pre-factura con alguna solicitud pendiente (rechazo, cambios
        // o timbrado). Se muestran en una tabla independiente arriba del lector de XML.
        $billingRequests = SaleInvoiceDocument::with([
                'sale.user', 'sale.branch.parent', 'sale.branch.media', 'sale.media',
                'sale.invoiceDocuments', 'sale.saleProducts.product.media',
                'sale.saleProducts.product.parent.media', 'sale.quote',
                'sale.cancellationRequests.media',
            ])
            ->where('type', SaleInvoiceDocument::TYPE_PRE_INVOICE)
            // Solicitudes que siguen requiriendo atención: rechazos, cambios
            // solicitados y timbrados pendientes de registrar su factura.
            ->where(function ($query) {
                $query->whereIn('status', [
                    SaleInvoiceDocument::STATUS_REJECTED,
                    SaleInvoiceDocument::STATUS_CHANGES_REQUESTED,
                ])
                    // Una solicitud de timbrado se resuelve cuando la pre-factura
                    // ya tiene registrada su factura timbrada vigente.
                    ->orWhere(function ($stampingQuery) {
                        $stampingQuery->where('status', SaleInvoiceDocument::STATUS_STAMPING_REQUESTED)
                            ->whereDoesntHave('invoiceDocuments', function ($invoices) {
                                $invoices->where('type', SaleInvoiceDocument::TYPE_INVOICE)
                                    ->where(function ($statusQuery) {
                                        $statusQuery->whereNull('status')
                                            ->orWhere('status', '!=', SaleInvoiceDocument::STATUS_CANCELLED);
                                    });
                            });
                    });
            })
            ->whereHas('sale', fn ($q) => $q->whereNotIn('status', ['Pendiente', 'Cancelada']))
            ->latest('updated_at')
            ->limit(50)
            ->get();

        // Las solicitudes de cancelación de facturas timbradas se muestran en la
        // misma tabla de solicitudes, resaltadas y con su propio tipo.
        $cancellationRequests = InvoiceCancellationRequest::with([
                'sale.user', 'sale.branch.parent', 'sale.branch.media', 'sale.media',
                'sale.invoiceDocuments', 'sale.saleProducts.product.media',
                'sale.saleProducts.product.parent.media', 'sale.quote',
                'sale.cancellationRequests.media', 'media',
            ])
            ->where('status', InvoiceCancellationRequest::STATUS_PENDING)
            ->whereHas('sale', fn ($q) => $q->whereNotIn('status', ['Pendiente', 'Cancelada']))
            ->latest('updated_at')
            ->limit(50)
            ->get()
            ->map(fn (InvoiceCancellationRequest $cancellation) => [
                'id' => 'cancellation-' . $cancellation->id,
                'request_type' => 'cancellation',
                'folio' => $cancellation->folio,
                'status' => 'Cancelación de factura',
                'review_reason' => $cancellation->reason_label,
                'stamping_requested_at' => null,
                'reviewed_at' => $cancellation->requested_at,
                'updated_at' => $cancellation->updated_at,
                'sale' => $cancellation->sale,
            ]);

        $billingRequests = collect($billingRequests->all())
            ->concat($cancellationRequests)
            ->sortByDesc(function ($item) {
                $updatedAt = $item instanceof \Illuminate\Database\Eloquent\Model
                    ? $item->updated_at
                    : ($item['updated_at'] ?? null);

                return $updatedAt ? $updatedAt->getTimestamp() : 0;
            })
            ->values();

        return Inertia::render('Billing/Index', [
            'kpis' => $kpis,
            'salesForBilling' => $salesForBilling,
            'billingRequests' => $billingRequests,
            // Agregamos el mes_año a las propiedades que regresan a Vue para mantener el estado
            'filtersProp' => array_merge(
                $request->only('billing_status', 'search', 'kpi_filter'),
                ['month_year' => $monthYear]
            ),
        ]);
    }

    public function updateFolios(Request $request, Sale $sale)
    {
        $validated = $request->validate([
            'pre_invoice_folio' => 'nullable|string|max:255',
            'stamped_invoice_folio' => 'nullable|string|max:255',
        ]);

        // Los folios ya registrados se conservan: eliminarlos es una acción
        // explícita con el botón de eliminar, nunca desde el formulario.
        $validated['pre_invoice_folio'] = $this->mergeFolios(
            $validated['pre_invoice_folio'] ?? null,
            $sale->invoiceDocuments()
                ->where('type', SaleInvoiceDocument::TYPE_PRE_INVOICE)
                ->pluck('folio')
                ->all()
        );

        $validated['stamped_invoice_folio'] = $this->mergeFolios(
            $validated['stamped_invoice_folio'] ?? null,
            $sale->invoiceDocuments()
                ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
                ->where(function ($query) {
                    $query->whereNull('status')
                        ->orWhere('status', '!=', SaleInvoiceDocument::STATUS_CANCELLED);
                })
                ->pluck('folio')
                ->all()
        );

        // AUTOMATIZACIÓN DE ESTATUS
        if ($request->filled('stamped_invoice_folio')) {
            $validated['billing_status'] = 'Timbrada';
            // Al quedar timbrada la orden, la revisión de la pre-factura deja de estar pendiente.
            $validated['pre_invoice_status'] = null;
        } elseif ($request->filled('pre_invoice_folio')) {
            $validated['billing_status'] = 'Pre-facturada';
        }

        $sale->update($validated);

        // Cada folio capturado se convierte en un documento con sus archivos y su
        // propio estado de revisión.
        $sale->syncInvoiceDocuments();

        return back()->with('success', 'Folios actualizados correctamente.');
    }

    /**
     * Une los folios enviados con los ya registrados (sin duplicados).
     */
    private function mergeFolios(?string $submitted, array $existing): ?string
    {
        $folios = collect(explode(',', (string) $submitted))
            ->merge($existing)
            ->map(fn ($folio) => trim((string) $folio))
            ->filter()
            ->unique()
            ->values();

        return $folios->isEmpty() ? null : $folios->implode(', ');
    }

    /**
     * Registra un folio de factura timbrada desde el modal de detalles.
     * Puede quedar vinculado a una pre-factura o registrarse de forma independiente.
     */
    public function storeInvoiceDocument(Request $request, Sale $sale)
    {
        abort_unless(
            $request->user()->hasPermissionTo('Crear facturas'),
            403,
            'Solo el personal encargado de facturas puede registrar folios de factura.'
        );

        $validated = $request->validate([
            'folio' => ['required', 'string', 'max:255'],
            'pre_invoice_document_id' => ['nullable', 'integer'],
        ], [
            'folio.required' => 'Escribe el folio de la factura timbrada.',
        ]);

        $folio = trim($validated['folio']);

        $preInvoice = null;
        if (!empty($validated['pre_invoice_document_id'])) {
            $preInvoice = $sale->invoiceDocuments()
                ->whereKey($validated['pre_invoice_document_id'])
                ->where('type', SaleInvoiceDocument::TYPE_PRE_INVOICE)
                ->first();

            if (!$preInvoice) {
                return back()->withErrors([
                    'folio' => 'La pre-factura seleccionada no pertenece a esta orden.',
                ]);
            }

            // Solo se puede timbrar una pre-factura aceptada o con timbrado solicitado.
            $stampableStatuses = [
                SaleInvoiceDocument::STATUS_ACCEPTED,
                SaleInvoiceDocument::STATUS_STAMPING_REQUESTED,
            ];

            if (!in_array($preInvoice->status, $stampableStatuses, true)) {
                return back()->withErrors([
                    'folio' => 'Para registrar folio de factura timbrada es necesario que se acepte la pre-factura.',
                ]);
            }
        }

        $existing = $sale->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->where('folio', $folio)
            ->first();

        if ($existing) {
            // Un folio registrado desde el selector (sin pre-factura) se puede
            // vincular desde la columna derecha de su pre-factura sin duplicarlo.
            $canLink = $preInvoice
                && !$existing->pre_invoice_document_id
                && !$existing->isCancelled();

            if ($canLink) {
                $existing->update([
                    'pre_invoice_document_id' => $preInvoice->id,
                    'is_independent' => false,
                ]);

                $sale->refreshStampedInvoiceFolios();

                return back()->with('success', 'Factura timbrada vinculada a su pre-factura.');
            }

            if ($preInvoice && (int) $existing->pre_invoice_document_id === (int) $preInvoice->id) {
                return back()->with('success', 'La factura ya está vinculada a esta pre-factura.');
            }

            return back()->withErrors([
                'folio' => 'Ya existe una factura con ese folio en esta orden.',
            ]);
        }

        $sale->addInvoiceDocument($folio, $preInvoice, $preInvoice === null);

        return back()->with('success', 'Folio de factura timbrada registrado correctamente.');
    }

    /**
     * Elimina un folio (pre-factura o factura) con sus archivos.
     * Solo se elimina el documento indicado; el otro tipo se conserva.
     */
    public function destroyInvoiceDocument(Request $request, Sale $sale, SaleInvoiceDocument $document)
    {
        abort_unless(
            $request->user()->hasPermissionTo('Crear facturas'),
            403,
            'Solo el personal encargado de facturas puede eliminar folios.'
        );

        abort_unless((int) $document->sale_id === (int) $sale->id, 404);

        // El tipo enviado por el frontend debe coincidir con el documento: evita
        // que una petición desfasada elimine el folio equivocado.
        $expectedType = $request->input('type');
        if ($expectedType && $document->type !== $expectedType) {
            abort(422, 'El folio seleccionado no corresponde al tipo indicado.');
        }

        $label = $document->type === SaleInvoiceDocument::TYPE_PRE_INVOICE ? 'Pre-factura' : 'Factura';
        $folio = $document->folio;

        $sale->deleteInvoiceDocument($document);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $sale->refresh();
            $sale->load([
                'contact', 'user', 'branch.parent', 'branch.media', 'media', 'invoiceDocuments',
                'saleProducts.product.media', 'saleProducts.product.parent.media', 'quote',
            ]);

            return response()->json([
                'message' => "{$label} {$folio} eliminada correctamente.",
                'sale' => $sale,
            ]);
        }

        return back()->with('success', "{$label} {$folio} eliminada correctamente.");
    }

    /**
     * Devuelve los datos de una orden para refrescar el modal de facturación sin
     * depender de que la orden siga apareciendo en las tablas del dashboard.
     */
    public function details(Request $request, Sale $sale)
    {
        abort_unless(
            $request->user()->hasAnyPermission(['Ver facturas', 'Crear facturas']),
            403,
            'Solo el personal de facturación puede consultar estos datos.'
        );

        $sale->load([
            'contact', 'user', 'branch.parent', 'branch.media', 'media', 'invoiceDocuments',
            'saleProducts.product.media', 'saleProducts.product.parent.media', 'quote',
            'cancellationRequests.media',
        ]);

        return response()->json($sale);
    }

    /**
     * Completa una solicitud de cancelación: registra la factura sustituta con
     * sus archivos PDF/XML, guarda la evidencia de la cancelación y notifica al
     * vendedor.
     */
    public function completeCancellationRequest(Request $request, Sale $sale, InvoiceCancellationRequest $cancellationRequest)
    {
        $user = $request->user();

        abort_unless(
            $user->hasPermissionTo('Crear facturas'),
            403,
            'Solo el personal encargado de facturas puede completar cancelaciones.'
        );

        abort_unless((int) $cancellationRequest->sale_id === (int) $sale->id, 404);

        if (! $cancellationRequest->isPending()) {
            return back()->withErrors([
                'cancellation' => 'Esta solicitud de cancelación ya fue procesada.',
            ]);
        }

        $request->validate([
            'replacement_pdf' => ['nullable', 'array'],
            'replacement_pdf.*' => ['file', 'mimes:pdf', 'max:10240'],
            'replacement_xml' => ['nullable', 'array'],
            'replacement_xml.*' => ['file', 'mimes:xml,txt', 'max:10240'],
            'replacement_folio' => ['nullable', 'string', 'max:255'],
            'cancellation_evidence' => ['nullable', 'array', 'max:3'],
            'cancellation_evidence.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'processing_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'replacement_pdf.*.mimes' => 'Los archivos de la factura sustituta deben ser PDF.',
            'replacement_xml.*.mimes' => 'Los archivos de la factura sustituta deben ser XML.',
            'cancellation_evidence.max' => 'Puedes adjuntar como máximo 3 imágenes de evidencia.',
            'cancellation_evidence.*.image' => 'La evidencia debe ser una imagen.',
            'cancellation_evidence.*.mimes' => 'La evidencia debe ser una imagen JPG, PNG o WEBP.',
        ]);

        $pdfFiles = $request->file('replacement_pdf') ?? [];
        $xmlFiles = $request->file('replacement_xml') ?? [];

        if (empty($pdfFiles) && empty($xmlFiles)) {
            return back()->withErrors([
                'replacement_pdf' => 'Adjunta al menos un archivo PDF o XML de la factura que sustituye a la cancelada.',
            ]);
        }

        $replacementFolio = trim((string) ($request->input('replacement_folio') ?: $cancellationRequest->replacement_folio));

        if ($replacementFolio === '') {
            return back()->withErrors([
                'replacement_folio' => 'Indica el folio de la factura nueva que sustituye a la cancelada.',
            ]);
        }

        $cancelledDocument = $cancellationRequest->document;

        // La factura anterior deja de ser la vigente, pero se conserva para el
        // historial y para poder alternar entre ambas tarjetas en los detalles.
        $cancelledDocument?->update([
            'status' => SaleInvoiceDocument::STATUS_CANCELLED,
        ]);

        // La factura sustituta queda registrada como la vigente y vinculada a la
        // misma pre-factura, para que se muestre en el mismo lugar.
        $sale->addInvoiceDocument(
            $replacementFolio,
            $cancelledDocument?->preInvoiceDocument,
            $cancelledDocument?->preInvoiceDocument === null
        );

        $mediaProperties = array_merge([
            'folio' => $replacementFolio,
            'document_type' => SaleInvoiceDocument::TYPE_INVOICE,
        ], $this->uploaderProperties($user));

        foreach ($pdfFiles as $file) {
            $sale->addMedia($file)
                ->withCustomProperties($mediaProperties)
                ->toMediaCollection('invoice_pdf');
        }

        foreach ($xmlFiles as $file) {
            $sale->addMedia($file)
                ->withCustomProperties($mediaProperties)
                ->toMediaCollection('invoice_xml');
        }

        foreach ($request->file('cancellation_evidence') ?? [] as $image) {
            $cancellationRequest->addMedia($image)
                ->withCustomProperties($this->uploaderProperties($user))
                ->toMediaCollection('cancellation_evidence');
        }

        $cancellationRequest->update([
            'status' => InvoiceCancellationRequest::STATUS_COMPLETED,
            'replacement_folio' => $replacementFolio,
            'processed_by_id' => $user->id,
            'processed_by_name' => $user->name,
            'processed_at' => now(),
            'processing_notes' => $request->input('processing_notes'),
        ]);

        $saleFolio = ($sale->type === 'muestra' ? 'OM-' : 'OV-') . $sale->id;

        if ($sale->user && (int) $sale->user->id !== (int) $user->id) {
            $sale->user->notify(new SaleBillingUpdateNotification(
                $sale,
                "La factura {$cancellationRequest->folio} de la {$saleFolio} fue CANCELADA. "
                . "La factura {$replacementFolio} la sustituye y ya están disponibles sus archivos (PDF/XML)."
            ));
        }

        Log::info("Cancelación de la factura {$cancellationRequest->folio} (sustituida por {$replacementFolio}) completada en la órden #{$sale->id} por el usuario {$user->id}");

        return back()->with('success', 'Cancelación de factura registrada y factura sustituta cargada.');
    }

    /**
     * Propiedades que identifican a quien sube los archivos, para el historial.
     */
    private function uploaderProperties($user): array
    {
        return [
            'uploaded_by_id' => $user?->id,
            'uploaded_by_name' => $user?->name,
        ];
    }

    // Nuevo método para manejar la exportación
    public function report(Request $request)
    {
        $type = $request->type; // 'sin_prefactura', 'prefacturadas', 'timbradas', 'todas'
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        $query = Sale::with(['branch.parent']);

        // Filtrar por fechas si existen
        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [
                Carbon::parse($startDate)->startOfDay(), 
                Carbon::parse($endDate)->endOfDay()
            ]);
        }

        // Filtrar por el tipo de reporte solicitado
        switch ($type) {
            case 'sin_prefactura':
                $query->whereNull('pre_invoice_folio');
                break;
            case 'prefacturadas':
                $query->whereNotNull('pre_invoice_folio')->whereNull('stamped_invoice_folio');
                break;
            case 'timbradas':
                $query->whereNotNull('stamped_invoice_folio');
                break;
        }

        // Aseguramos cargar las relaciones que utiliza el componente (branch, invoices, payments, etc.)
        // Si tu modelo Sale tiene la relación 'invoices', asegúrate de agregarla aquí:
        // $query->with(['branch', 'invoices.payments']);
        
        $data = $query->get();

        // Renderizamos el componente de Vue enviando las propiedades que espera
        return Inertia::render('Billing/Report', [
            'sales' => $data,
            'report_dates' => [
                'start' => $startDate,
                'end' => $endDate
            ]
        ]);
    }

    /**
     * Página individual de la plantilla de factura (se abre en una pestaña nueva).
     * Los datos del XML se leen desde localStorage en el frontend.
     */
    public function invoiceTemplate()
    {
        return Inertia::render('Billing/InvoiceTemplate');
    }
}