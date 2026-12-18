<?php

namespace App\Http\Controllers;

use App\Models\InvoiceCancellationRequest;
use App\Models\Sale;
use App\Models\SaleInvoiceDocument;
use App\Notifications\SaleBillingUpdateNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'contact', 'user', 'branch.parent', 'branch.media', 'media', 'invoiceDocuments.versions',
            'saleProducts.product.media', 'saleProducts.product.parent.media', 'quote',
            'cancellationRequests.media',
        ];

        // 2. Query Principal para la tabla (también filtrada por mes/año).
        // Solo se muestran órdenes autorizadas (o que ya avanzaron); nunca las "Pendiente".
        $search = trim((string) $request->input('search'));
        $folioSaleId = $this->folioSearchSaleId($search);

        $query = Sale::where('id', '>=', $minSaleId)
            ->where('status', '!=', 'Pendiente')
            ->with($modalRelations);

        // La búsqueda por folio (OV-#### / OM-####) ignora el mes seleccionado:
        // el folio identifica la orden aunque pertenezca a otro mes.
        if ($folioSaleId === null) {
            $query->whereYear('created_at', $year)->whereMonth('created_at', $month);
        }

        // Filtro: Estado de Facturación
        if ($request->filled('billing_status')) {
            $query->where('billing_status', $request->billing_status);
        }

        // Filtro: Búsqueda (Folio de OV, RFC, Nombre de Sucursal, Razon Social)
        if ($folioSaleId !== null) {
            $query->where('id', $folioSaleId);
        } elseif ($search !== '') {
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
                'sale.invoiceDocuments.versions', 'sale.saleProducts.product.media',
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
                'sale.invoiceDocuments.versions', 'sale.saleProducts.product.media',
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
     * Devuelve el id de la orden cuando la búsqueda es un folio (OV-5753,
     * OM-5753 o solo el número). En ese caso la búsqueda no se limita al mes
     * seleccionado porque el folio identifica la orden en cualquier mes.
     */
    private function folioSearchSaleId(string $search): ?int
    {
        if (! preg_match('/^(?:OV|OM)?[\s\-]*(\d{1,10})$/i', $search, $matches)) {
            return null;
        }

        return (int) $matches[1];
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

            // El folio se puede registrar aunque la pre-factura aún no esté
            // aceptada: el estado se muestra como aviso en el modal, pero no
            // bloquea el registro (útil para órdenes antiguas).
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
     * Cambia el nombre de un folio sin eliminarlo. Los archivos, la evidencia y
     * las referencias de cancelación que usaban el folio anterior se actualizan.
     */
    public function updateInvoiceDocument(Request $request, Sale $sale, SaleInvoiceDocument $document)
    {
        abort_unless(
            $request->user()->hasPermissionTo('Crear facturas'),
            403,
            'Solo el personal encargado de facturas puede editar folios.'
        );

        abort_unless((int) $document->sale_id === (int) $sale->id, 404);

        $validated = $request->validate([
            'folio' => ['required', 'string', 'max:255'],
        ], [
            'folio.required' => 'Escribe el folio.',
        ]);

        $oldFolio = $document->folio;
        $newFolio = trim($validated['folio']);

        if ($newFolio === $oldFolio) {
            return back()->with('success', 'El folio no cambió.');
        }

        $duplicated = $sale->invoiceDocuments()
            ->where('type', $document->type)
            ->where('folio', $newFolio)
            ->where('id', '!=', $document->id)
            ->exists();

        if ($duplicated) {
            return back()->withErrors([
                'folio' => 'Ya existe un folio con ese nombre en esta orden.',
            ]);
        }

        DB::transaction(function () use ($sale, $document, $oldFolio, $newFolio) {
            $document->update(['folio' => $newFolio]);

            // Los archivos y la evidencia del folio lo acompañan al nuevo nombre.
            $collections = $document->type === SaleInvoiceDocument::TYPE_PRE_INVOICE
                ? ['pre_invoice_pdf', 'pre_invoice_xml', 'pre_invoice_review_evidence']
                : ['invoice_pdf', 'invoice_xml'];

            $sale->media()
                ->whereIn('collection_name', $collections)
                ->get()
                ->filter(fn ($file) => ($file->custom_properties['folio'] ?? null) === $oldFolio)
                ->each(fn ($file) => $file->update([
                    'custom_properties' => array_merge($file->custom_properties ?? [], [
                        'folio' => $newFolio,
                        'document_type' => $document->type,
                    ]),
                ]));

            // Referencias del folio en solicitudes de cancelación.
            $sale->cancellationRequests()
                ->where('folio', $oldFolio)
                ->update(['folio' => $newFolio]);

            $sale->cancellationRequests()
                ->where('replacement_folio', $oldFolio)
                ->update(['replacement_folio' => $newFolio]);

            $sale->refreshInvoiceFolios($document->type);
        });

        Log::info("Folio {$oldFolio} renombrado a {$newFolio} en la órden #{$sale->id} por el usuario " . $request->user()->id);

        return back()->with('success', "Folio {$oldFolio} actualizado a {$newFolio}.");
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
                'contact', 'user', 'branch.parent', 'branch.media', 'media', 'invoiceDocuments.versions',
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
     * Asigna un archivo ya cargado (PDF/XML) al folio indicado. Sirve para
     * corregir la asignación de las cargas antiguas que quedaron sin folio.
     */
    public function assignInvoiceMedia(Request $request, Sale $sale, int $media)
    {
        abort_unless(
            $request->user()->hasPermissionTo('Crear facturas'),
            403,
            'Solo el personal encargado de facturas puede asignar archivos a un folio.'
        );

        $validated = $request->validate([
            'folio' => ['required', 'string', 'max:255'],
            'invoice_kind' => ['required', 'in:pre_invoice,invoice'],
        ]);

        $document = $sale->invoiceDocuments()
            ->where('type', $validated['invoice_kind'])
            ->where('folio', $validated['folio'])
            ->first();

        if (! $document) {
            return back()->withErrors([
                'folio' => 'El folio indicado no pertenece a esta orden.',
            ]);
        }

        $invoiceMedia = $sale->media()
            ->whereKey($media)
            ->whereIn('collection_name', ['invoice_pdf', 'invoice_xml', 'pre_invoice_pdf', 'pre_invoice_xml'])
            ->firstOrFail();

        $kind = str_ends_with($invoiceMedia->collection_name, '_xml') ? 'xml' : 'pdf';

        if ($document->type === SaleInvoiceDocument::TYPE_PRE_INVOICE && $kind === 'xml') {
            return back()->withErrors([
                'folio' => 'La pre-factura solo maneja archivos PDF; el XML es exclusivo de la factura timbrada.',
            ]);
        }

        $customProperties = array_merge($invoiceMedia->custom_properties ?? [], [
            'folio' => $document->folio,
            'document_type' => $document->type,
        ]);

        if ($document->type === SaleInvoiceDocument::TYPE_PRE_INVOICE) {
            $version = $document->ensureCurrentVersion();
            $customProperties['version_id'] = $version->id;
            $customProperties['version_number'] = $version->version_number;
        }

        $invoiceMedia->update([
            'collection_name' => $document->type . '_' . $kind,
            'custom_properties' => $customProperties,
        ]);

        // Un archivo nuevo en una factura timbrada exige que el vendedor vuelva
        // a confirmar su entrega.
        if ($document->type === SaleInvoiceDocument::TYPE_INVOICE) {
            $document->update([
                'delivery_reviewed_at' => null,
                'delivery_reviewed_by_name' => null,
            ]);
        }

        Log::info("Archivo de factura #{$invoiceMedia->id} asignado al folio {$document->folio} de la órden #{$sale->id} por el usuario " . $request->user()->id);

        return back()->with('success', 'Archivo asignado al folio correctamente.');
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

        // Las órdenes antiguas guardaron los folios como texto: al abrir el
        // detalle se generan sus documentos para mostrar las tarjetas de cada
        // folio. Los archivos antiguos se asignan manualmente desde el modal.
        $sale->materializeLegacyInvoiceDocuments();

        $sale->load([
            'contact', 'user', 'branch.parent', 'branch.media', 'media', 'invoiceDocuments.versions',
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