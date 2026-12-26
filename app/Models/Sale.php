<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class Sale extends Model implements HasMedia, Auditable
{
    use InteractsWithMedia, AuditableTrait;

    protected $fillable = [
        'id',
        'branch_id',
        'quote_id',
        'contact_id',
        'user_id',
        'invoice_id',
        'currency',
        'type',
        'status',
        'has_low_price', // NUEVO: Bandera de precio bajo
        'oce_name',
        'oce_status',
        'order_via',
        'notes',
        'invoice_footer',
        'invoice_observations',
        'promise_date',
        'is_high_priority',
        'total_amount',
        'freight_option',
        'freight_cost',
        'tooling_cost',
        'authorized_user_name',
        'authorized_at',
        'authorization_withdrawn_for_edit', // autorización retirada solo para editar
        'shipping_option', // indica cuantas parcialidades tiene la venta

        // campos de facturación
        'pre_invoice_folio', // folio de pre-factura (si aplica)
        'stamped_invoice_folio', // folio de factura timbrada (si aplica)
        'billing_status', // nuevo campo para indicar el estatus de facturación ('Pendiente Pre-factura', 'Pre-facturada', 'Pendiente Timbrado', 'Timbrada')
        'pre_invoice_status', // revisión de la pre-factura por el cliente: Aceptada, Rechazada, Cambios solicitados, Timbrado solicitado
        'pre_invoice_review_reason', // justificación del rechazo o de los cambios solicitados
        'pre_invoice_reviewed_at',
        'pre_invoice_reviewed_by_name',
        'stamping_requested_at',
        'stamping_requested_by_name',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'authorized_at' => 'datetime',
        'promise_date' => 'date',
        'is_high_priority' => 'boolean',
        'has_low_price' => 'boolean', // NUEVO: Casteo a booleano
        'authorization_withdrawn_for_edit' => 'boolean',
        'pre_invoice_reviewed_at' => 'datetime',
        'stamping_requested_at' => 'datetime',
    ];

    protected $appends = ['utility_data', 'production_summary'];

    // --- RELACIONES ---

    /** Una venta pertenece a un usuario (quien la creó) */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Una venta puede tener muchas facturas.
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Muestra la primer factura para ahorrar memoria en index de ventas.
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * Pre-facturas y facturas timbradas registradas por folio.
     */
    public function invoiceDocuments(): HasMany
    {
        return $this->hasMany(SaleInvoiceDocument::class);
    }

    /**
     * Solicitudes de cancelación de facturas timbradas de la orden.
     */
    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(InvoiceCancellationRequest::class);
    }

    /**
     * Sincroniza los documentos de facturación con los folios capturados en la
     * orden. Solo crea los documentos faltantes: eliminar un folio es una acción
     * explícita (`deleteInvoiceDocument`) para no borrar datos por error.
     */
    public function syncInvoiceDocuments(): void
    {
        $this->syncInvoiceDocumentsOfType(SaleInvoiceDocument::TYPE_PRE_INVOICE, $this->pre_invoice_folio);
        $this->syncInvoiceDocumentsOfType(SaleInvoiceDocument::TYPE_INVOICE, $this->stamped_invoice_folio);

        $this->unsetRelation('invoiceDocuments');
    }

    private function syncInvoiceDocumentsOfType(string $type, ?string $value): void
    {
        $folios = collect(explode(',', (string) $value))
            ->map(fn ($folio) => trim($folio))
            ->filter()
            ->unique()
            ->values();

        foreach ($folios as $folio) {
            $this->invoiceDocuments()->firstOrCreate(
                [
                    'type' => $type,
                    'folio' => $folio,
                ],
                [
                    // Los folios capturados con el selector "Folios Factura Timbrada"
                    // no pertenecen a ninguna pre-factura: se registran como
                    // independientes. Para vincularlos se usa la columna derecha
                    // de su pre-factura correspondiente.
                    'is_independent' => $type === SaleInvoiceDocument::TYPE_INVOICE,
                ]
            );
        }
    }

    /**
     * Crea los documentos que falten a partir de los folios capturados antes de
     * existir `sale_invoice_documents` (OVs antiguas). Las facturas quedan sin
     * vínculo para emparejarse por orden con su pre-factura y poder recibir sus
     * archivos. Solo actúa cuando la orden aún no tiene documentos de ese tipo.
     */
    public function materializeLegacyInvoiceDocuments(): void
    {
        $created = false;

        $foliosByType = [
            SaleInvoiceDocument::TYPE_PRE_INVOICE => $this->pre_invoice_folio,
            SaleInvoiceDocument::TYPE_INVOICE => $this->stamped_invoice_folio,
        ];

        foreach ($foliosByType as $type => $value) {
            if ($this->invoiceDocuments()->where('type', $type)->exists()) {
                continue;
            }

            $folios = collect(explode(',', (string) $value))
                ->map(fn ($folio) => trim((string) $folio))
                ->filter()
                ->unique()
                ->values();

            foreach ($folios as $folio) {
                $this->invoiceDocuments()->firstOrCreate(
                    ['type' => $type, 'folio' => $folio],
                    ['is_independent' => false]
                );

                $created = true;
            }
        }

        if ($created) {
            $this->unsetRelation('invoiceDocuments');
        }
    }

    /**
     * Registra un folio de factura timbrada, opcionalmente vinculado a la
     * pre-factura que le dio origen. Mantiene `stamped_invoice_folio` en sincronía.
     */
    public function addInvoiceDocument(string $folio, ?SaleInvoiceDocument $preInvoice = null, bool $independent = false): SaleInvoiceDocument
    {
        $folio = trim($folio);

        $document = $this->invoiceDocuments()->firstOrCreate(
            [
                'type' => SaleInvoiceDocument::TYPE_INVOICE,
                'folio' => $folio,
            ],
            [
                'pre_invoice_document_id' => $preInvoice?->id,
                'is_independent' => $independent,
            ]
        );

        if ($preInvoice && (int) $document->pre_invoice_document_id !== (int) $preInvoice->id) {
            $document->update([
                'pre_invoice_document_id' => $preInvoice->id,
                'is_independent' => false,
            ]);
        }

        $this->refreshStampedInvoiceFolios();

        return $document;
    }

    /**
     * Reescribe los campos de folios (`pre_invoice_folio` / `stamped_invoice_folio`)
     * a partir de los documentos registrados y ajusta el estatus de facturación.
     */
    public function refreshInvoiceFolios(string $type): void
    {
        $field = $type === SaleInvoiceDocument::TYPE_PRE_INVOICE ? 'pre_invoice_folio' : 'stamped_invoice_folio';

        // Las facturas canceladas se conservan en el historial, pero ya no forman
        // parte de los folios vigentes de la orden.
        $folios = $this->invoiceDocuments()
            ->where('type', $type)
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', SaleInvoiceDocument::STATUS_CANCELLED);
            })
            ->orderBy('id')
            ->pluck('folio')
            ->implode(', ');

        $hasInvoices = $this->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', SaleInvoiceDocument::STATUS_CANCELLED);
            })
            ->exists();
        $hasPreInvoices = $this->invoiceDocuments()->where('type', SaleInvoiceDocument::TYPE_PRE_INVOICE)->exists();

        $billingStatus = $hasInvoices
            ? 'Timbrada'
            : ($hasPreInvoices ? 'Pre-facturada' : 'Pendiente Pre-factura');

        $this->updateQuietly([
            $field => $folios !== '' ? $folios : null,
            'billing_status' => $billingStatus,
        ]);

        $this->unsetRelation('invoiceDocuments');
    }

    /**
     * Reescribe el campo `stamped_invoice_folio` con los folios registrados.
     */
    public function refreshStampedInvoiceFolios(): void
    {
        $this->refreshInvoiceFolios(SaleInvoiceDocument::TYPE_INVOICE);
    }

    /**
     * Elimina un folio (pre-factura o factura) junto con sus archivos.
     * Las facturas vinculadas a una pre-factura eliminada quedan sin vínculo.
     */
    public function deleteInvoiceDocument(SaleInvoiceDocument $document): void
    {
        $folio = $document->folio;
        $type = $document->type;

        if ($type === SaleInvoiceDocument::TYPE_PRE_INVOICE) {
            // Las facturas timbradas no se eliminan: solo pierden el vínculo para
            // conservar los comprobantes ya registrados.
            $this->invoiceDocuments()
                ->where('pre_invoice_document_id', $document->id)
                ->update([
                    'pre_invoice_document_id' => null,
                    'is_independent' => true,
                ]);
        }

        $this->deleteDocumentMedia($type, $folio);

        $document->delete();

        $this->refreshInvoiceFolios($type);
    }

    private function deleteDocumentMedia(string $type, string $folio): void
    {
        $collections = $type === SaleInvoiceDocument::TYPE_PRE_INVOICE
            ? ['pre_invoice_pdf', 'pre_invoice_xml', 'pre_invoice_review_evidence']
            : ['invoice_pdf', 'invoice_xml'];

        $this->media()
            ->whereIn('collection_name', $collections)
            ->get()
            ->filter(fn ($file) => ($file->custom_properties['folio'] ?? null) === $folio)
            ->each(fn ($file) => $file->delete());
    }

    /**
     * Indica si la pre-factura de un folio ya tiene su archivo PDF cargado.
     * La pre-factura no lleva XML: el XML corresponde únicamente al timbrado.
     */
    public function hasPreInvoiceFiles(string $folio): bool
    {
        return $this->media()
            ->where('collection_name', 'pre_invoice_pdf')
            ->get()
            ->contains(fn ($file) => ($file->custom_properties['folio'] ?? null) === $folio);
    }

    /**
     * Indica si una factura timbrada ya tiene archivos PDF/XML cargados.
     */
    public function hasInvoiceFiles(string $folio): bool
    {
        return $this->media()
            ->whereIn('collection_name', ['invoice_pdf', 'invoice_xml'])
            ->get()
            ->contains(fn ($file) => ($file->custom_properties['folio'] ?? null) === $folio);
    }

    /**
     * Indica si ya se subió al menos un archivo de una factura timbrada. Cuando
     * esto sucede, la pre-factura ya no admite cambios ni solicitudes.
     */
    public function hasUploadedStampedInvoiceFile(): bool
    {
        $folios = $this->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->pluck('folio');

        if ($folios->isEmpty()) {
            return false;
        }

        return $this->media()
            ->whereIn('collection_name', ['invoice_pdf', 'invoice_xml'])
            ->get()
            ->contains(fn ($file) => in_array(
                $file->custom_properties['folio'] ?? null,
                $folios->all(),
                true
            ));
    }

    /**
     * Indica si la pre-factura indicada ya tiene su factura timbrada con archivos
     * cargados. Se evalúa por pre-factura, porque una orden puede tener varias
     * pre-facturas y cada una mantiene su propio proceso de revisión.
     */
    public function hasUploadedStampedInvoiceFileFor(SaleInvoiceDocument $preInvoice): bool
    {
        $folios = $this->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->where('pre_invoice_document_id', $preInvoice->id)
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', SaleInvoiceDocument::STATUS_CANCELLED);
            })
            ->pluck('folio');

        if ($folios->isEmpty()) {
            return false;
        }

        return $this->media()
            ->whereIn('collection_name', ['invoice_pdf', 'invoice_xml'])
            ->get()
            ->contains(fn ($file) => in_array(
                $file->custom_properties['folio'] ?? null,
                $folios->all(),
                true
            ));
    }

    /**
     * Indica si un folio de pre-factura ya tiene evidencia de revisión registrada.
     * Si se indica una versión, solo considera la evidencia de esa versión.
     */
    public function hasInvoiceDocumentEvidence(string $folio, ?int $versionId = null): bool
    {
        return $this->media()
            ->where('collection_name', 'pre_invoice_review_evidence')
            ->get()
            ->contains(function ($file) use ($folio, $versionId) {
                if (($file->custom_properties['folio'] ?? null) !== $folio) {
                    return false;
                }

                if ($versionId === null) {
                    return true;
                }

                return (int) ($file->custom_properties['version_id'] ?? 0) === $versionId;
            });
    }

    /**
     * Elimina únicamente la evidencia de revisión de un documento de pre-factura.
     */
    public function clearInvoiceDocumentEvidence(string $folio): void
    {
        $this->media()
            ->where('collection_name', 'pre_invoice_review_evidence')
            ->get()
            ->filter(fn ($file) => ($file->custom_properties['folio'] ?? null) === $folio)
            ->each(fn ($file) => $file->delete());
    }

    /**
     * Elimina la evidencia de una versión específica sin tocar la de versiones
     * anteriores del mismo folio.
     */
    public function clearInvoiceDocumentVersionEvidence(string $folio, int $versionId): void
    {
        $this->media()
            ->where('collection_name', 'pre_invoice_review_evidence')
            ->get()
            ->filter(fn ($file) => ($file->custom_properties['folio'] ?? null) === $folio
                && (int) ($file->custom_properties['version_id'] ?? 0) === $versionId)
            ->each(fn ($file) => $file->delete());
    }

    /** contacto */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** Una venta pertenece a una sucursal */
    public function branch(): BelongsTo
    {
        // Asegúrate de tener un modelo Branch
        return $this->belongsTo(Branch::class);
    }

    /** Una venta puede pertenecer a una cotización */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
    
    /** Una venta tiene muchos productos */
    public function saleProducts(): HasMany
    {
        return $this->hasMany(SaleProduct::class);
    }

    /** Faltantes de inventario (adeudos) generados por la orden */
    public function shortages(): HasMany
    {
        return $this->hasMany(StockShortage::class);
    }

    /** Una venta tiene muchos envíos */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * Relación con los cambios de producto (Intercambios/RMA)
     */
    public function productExchanges(): HasMany
    {
        return $this->hasMany(ProductExchange::class);
    }

    public function productions(): HasManyThrough
    {
        return $this->hasManyThrough(Production::class, SaleProduct::class);
    }


    /**
     * Calcula y devuelve los datos de utilidad para la venta.
     *
     * @return array
     */
    public function getUtilityDataAttribute()
    {
        $totalSale = 0;
        $totalCost = 0;

        foreach ($this->saleProducts as $item) {
            // Asegurarse de que el producto y su costo existen
            if ($item->product) {
                $totalSale += $item->quantity * $item->price;
                $totalCost += $item->quantity * $item->product->cost;
            }
        }

        $profit = $totalSale - $totalCost;
        $percentage = ($totalCost > 0) ? ($profit / $totalCost) * 100 : 0;

        return [
            'total_sale' => $totalSale,
            'total_cost' => $totalCost,
            'profit' => $profit,
            'percentage' => $percentage,
        ];
    }

     /**
     * Calcula y devuelve un resumen del estado de producción para la venta.
     */
    public function getProductionSummaryAttribute()
    {
        if ($this->productions->isEmpty()) {
            return [
                'status' => 'Sin Producción',
                'total_productions' => 0,
                'completed_productions' => 0,
                'total_tasks' => 0,
                'completed_tasks' => 0,
                'percentage' => 0,
                'estimated_finish_at' => null,
                'estimated_finish_note' => null,
                'started_at' => null,
                'finished_at' => null,
            ];
        }

        // Obtener la fecha de inicio más temprana y la fecha de finalización más tardía.
        $startedAt = $this->productions->whereNotNull('started_at')->min('started_at');
        $finishedAt = $this->productions->whereNotNull('finished_at')->max('finished_at');
        // Fecha tentativa de término más lejana: cuando se espera que todo lo de la venta esté producido.
        $estimatedFinishAt = $this->productions->whereNotNull('estimated_finish_at')->max('estimated_finish_at');
        // Nota libre de la fecha tentativa (se usa cuando aún no hay fecha).
        $estimatedFinishNote = $this->productions->first(fn ($production) => filled($production->estimated_finish_note))?->estimated_finish_note;

        $statuses = $this->productions->pluck('status');
        $totalProductions = $statuses->count();
        $overallStatus = 'Pendiente'; // Estado por defecto

        // Lógica de prioridad para el estado general
        if ($statuses->contains('Sin material')) {
            $overallStatus = 'Sin material';
        } elseif ($statuses->every(fn ($status) => $status === 'Terminada')) {
            $overallStatus = 'Terminada';
        } elseif ($statuses->contains('En Proceso')) {
            $overallStatus = 'En Proceso';
        } elseif ($statuses->every(fn ($status) => $status === 'Pausada')) {
            $overallStatus = 'Pausada';
        }

        // Cálculo del progreso basado en tareas
        $totalTasks = 0;
        $completedTasks = 0;
        foreach ($this->productions as $production) {
            $totalTasks += $production->tasks->count();
            $completedTasks += $production->tasks->where('status', 'Terminada')->count();
        }

        return [
            'status' => $overallStatus,
            'total_productions' => $totalProductions,
            'completed_productions' => $this->productions->where('status', 'Terminada')->count(),
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'percentage' => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0,
            'estimated_finish_at' => $estimatedFinishAt,
            'estimated_finish_note' => $estimatedFinishNote,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
        ];
    }

    /**
     * START: New Method
     * Checks if the promise date has passed and updates the priority to high.
     */
    public function updatePriorityBasedOnPromiseDate()
    {
        // 1. Check if there is a promise date and priority is not already high
        if (!$this->promise_date || $this->is_high_priority) {
            return;
        }

        // 2. Check if the promise date is in the past
        if (Carbon::parse($this->promise_date)->startOfDay()->isPast()) {
            $this->is_high_priority = true;
            $this->save();
        }
    }

    /**
     * Actualiza el estatus de la venta basado en el estado de sus producciones y envíos.
     *
     * @return void
     */
    public function updateStatus()
    {
        $productions = $this->productions;
        $shipments = $this->shipments;
        
        $newStatus = $this->status; // Por defecto, mantener el estatus actual

        // Criterio 1: "Enviada" - Si hay envíos y TODOS están en estado "Enviado"
        if ($shipments->isNotEmpty() && $shipments->every('status', '==', 'Enviado')) {
            $newStatus = 'Enviada';
        }
        // Criterio 2: Producción Terminada - El estatus depende del tipo de Venta
        elseif ($productions->isNotEmpty() && $productions->every('status', '==', 'Terminada')) {
            // Si el tipo es 'venta', el siguiente paso es preparar el envío.
            if ($this->type === 'venta') {
                $newStatus = 'Preparando Envío';
            } 
            // Si el tipo es 'stock', la producción ha finalizado.
            elseif ($this->type === 'stock') {
                $newStatus = 'Stock Terminado';
            }
        }
        // Criterio 3: "En Producción" - Si hay al menos UNA producción (y no todas están terminadas)
        elseif ($productions->isNotEmpty()) {
            $newStatus = 'En Producción';
        }
        // Criterio 4: "En Proceso" - Si no hay ninguna producción asociada
        elseif ($productions->isEmpty()) {
            $newStatus = 'En Proceso';
        }
        
        // Actualizar y guardar solo si el estatus ha cambiado para ser más eficientes
        if ($this->status !== $newStatus) {
            $this->status = $newStatus;
            $this->save();
        }

        $this->registerShippingEntries();
    }

    /**
     * Indica si la produccion de la orden ya fue marcada como finalizada.
     */
    public function hasFinishedProduction(): bool
    {
        $productions = $this->relationLoaded('productions')
            ? $this->productions
            : $this->productions()->get();

        return $productions->isNotEmpty()
            && $productions->every(fn ($production) => $production->status === 'Terminada');
    }

    /**
     * La orden esta fisicamente lista para el area de embarques cuando su
     * produccion termino (o no requiere produccion y ya fue autorizada).
     */
    public function isReadyForShippingBoard(): bool
    {
        if ($this->type === 'muestra') {
            return (bool) $this->authorized_at;
        }

        if ($this->hasFinishedProduction()) {
            return true;
        }

        $productions = $this->relationLoaded('productions')
            ? $this->productions
            : $this->productions()->get();

        if ($productions->isNotEmpty() || !$this->authorized_at) {
            return false;
        }

        $saleProducts = $this->relationLoaded('saleProducts')
            ? $this->saleProducts
            : $this->saleProducts()->get();

        return !$saleProducts->contains(fn ($saleProduct) => (float) $saleProduct->quantity_to_produce > 0);
    }

    /**
     * Registra la entrada a embarques de los envios pendientes de la orden.
     */
    public function registerShippingEntries(): void
    {
        if (!$this->isReadyForShippingBoard()) {
            return;
        }

        $entryAt = $this->shippingEntryTimestamp();
        $saleWaitingOc = strtoupper(trim((string) $this->oce_status)) === 'EN ESPERA DE OC';

        $this->shipments()
            ->where('status', '!=', 'Enviado')
            ->whereNull('entered_shipping_at')
            ->get()
            ->each(function (Shipment $shipment) use ($entryAt, $saleWaitingOc) {
                $attributes = ['entered_shipping_at' => $entryAt];

                if ($saleWaitingOc && !$shipment->oc_wait_started_at) {
                    $attributes['oc_wait_started_at'] = $entryAt;
                    $attributes['oc_wait_reason'] = 'Orden en espera de OC (definido en la OV)';
                    $attributes['oc_wait_started_by'] = auth()->user()?->name ?? 'Sistema';
                }

                $shipment->forceFill($attributes)->save();

                ShipmentShippingEvent::create([
                    'shipment_id' => $shipment->id,
                    'type' => 'entrada',
                    'event_at' => $entryAt,
                    'user_name' => 'Sistema',
                    'description' => 'Ingreso automatico a embarques al finalizar produccion.',
                ]);
            });
    }

    private function shippingEntryTimestamp(): Carbon
    {
        $productions = $this->relationLoaded('productions')
            ? $this->productions
            : $this->productions()->get();

        if ($productions->isNotEmpty()) {
            $finishedAt = $productions->whereNotNull('finished_at')->max('finished_at');

            return $finishedAt ? Carbon::parse($finishedAt) : now();
        }

        return $this->authorized_at ? Carbon::parse($this->authorized_at) : now();
    }

    // --- SCOPES para filtrar por estatus de facturación ---
     public function scopePendingPreInvoice($query)
    {
        return $query->where('billing_status', 'Pendiente Pre-factura');
    }

    public function scopePreInvoiced($query)
    {
        return $query->where('billing_status', 'Pre-facturada');
    }

    public function scopePendingStamping($query)
    {
        return $query->where('billing_status', 'Pendiente Timbrado');
    }

    public function scopeStamped($query)
    {
        return $query->where('billing_status', 'Timbrada');
    }

    protected static function booted()
    {
        static::created(function ($sale) {
            // 1. Cambiar prospecto a cliente
            if ($sale->branch && $sale->branch->status === 'Prospecto') {
                $sale->branch->update(['status' => 'Cliente']);
            }

            // 2. Disparar notificación de creación de OV para cobranza
            \App\Jobs\NotifyBillingDepartmentJob::dispatch($sale, 'pre_invoice_required');
        });

        // Detectar cambios cuando se actualiza la venta
        static::updated(function ($sale) {
            
            // Lógica existente: Cambio a "En Proceso"
            if ($sale->wasChanged('status') && $sale->status === 'En Proceso') {
                if ($sale->billing_status === 'Pre-facturada') {
                    $sale->updateQuietly(['billing_status' => 'Pendiente Timbrado']);
                    \App\Jobs\NotifyBillingDepartmentJob::dispatch($sale, 'stamping_required');
                }
            }

            // LÓGICA NUEVA: Cambio a "En Producción"
            if ($sale->wasChanged('status') && $sale->status === 'En Producción') {
                
                // Caso 1: Ya existe pre factura, pero NO existe registro de timbrado
                if (!empty($sale->pre_invoice_folio) && empty($sale->stamped_invoice_folio)) {
                    // Opcional: Actualizar a "Pendiente Timbrado" si tus reglas de negocio lo permiten
                    $sale->updateQuietly(['billing_status' => 'Pendiente Timbrado']);
                    
                    \App\Jobs\NotifyBillingDepartmentJob::dispatch($sale, 'production_pending_stamping');
                }
                
                // Caso 2: No existe pre-factura (está vacía o nula)
                elseif (empty($sale->pre_invoice_folio)) {
                    \App\Jobs\NotifyBillingDepartmentJob::dispatch($sale, 'production_no_pre_invoice');
                }
            }

            if ($sale->wasChanged('oce_status')) {
                $oldOceStatus = strtoupper(trim((string) $sale->getOriginal('oce_status')));
                $newOceStatus = strtoupper(trim((string) $sale->oce_status));
                $userName = auth()->user()?->name ?? 'Sistema';

                if ($newOceStatus === 'EN ESPERA DE OC') {
                    $sale->shipments()
                        ->where('status', '!=', 'Enviado')
                        ->whereNull('oc_wait_started_at')
                        ->update([
                            'oc_wait_started_at' => now(),
                            'oc_wait_reason' => 'Orden en espera de OC (definido en la OV)',
                            'oc_wait_started_by' => $userName,
                        ]);
                } elseif ($oldOceStatus === 'EN ESPERA DE OC' && $newOceStatus !== 'EN ESPERA DE OC') {
                    $sale->shipments()
                        ->where('status', '!=', 'Enviado')
                        ->whereNull('oc_wait_ended_at')
                        ->get()
                        ->each(function (Shipment $shipment) use ($userName) {
                            $shipment->forceFill([
                                'oc_wait_started_at' => $shipment->oc_wait_started_at
                                    ?? $shipment->entered_shipping_at
                                    ?? now(),
                                'oc_wait_started_by' => $shipment->oc_wait_started_by ?? 'Estatus de la OV',
                                'oc_wait_reason' => $shipment->oc_wait_reason
                                    ?? 'Orden en espera de OC (definido en la OV)',
                                'oc_wait_ended_at' => now(),
                                'oc_wait_ended_by' => $userName,
                            ])->save();
                        });
                }
            }

        });
    }

    // --- MEDIA LIBRARY ---
    /**
     * Registra la colección de medios para los archivos de OCE
     * (orden de compra externa) adjuntos a la orden.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('oce_media');

        // Evidencia fotografica de la solicitud de la orden de compra al cliente
        // cuando la orden queda en espera de OC.
        $this->addMediaCollection('oce_request_evidence');

        // Archivos de la factura (PDF y XML). Una orden puede facturarse en más de
        // una factura, por lo que cada colección admite varios archivos.
        $this->addMediaCollection('invoice_pdf');
        $this->addMediaCollection('invoice_xml');

        // Archivos de la pre-factura enviada al cliente (solo PDF). La colección
        // pre_invoice_xml se conserva para poder leer cargas históricas.
        $this->addMediaCollection('pre_invoice_pdf');
        $this->addMediaCollection('pre_invoice_xml');

        // Evidencia (captura de WhatsApp/correo, etc.) de la aceptación, rechazo o
        // solicitud de cambios de la pre-factura.
        $this->addMediaCollection('pre_invoice_review_evidence');

        // Testigos de producción de la orden: producto terminado, producto empacado
        // con caja abierta y folio de producción. Se suben desde los detalles de
        // producción y se consultan desde los detalles de la orden.
        $this->addMediaCollection('production_testigo_product')->singleFile();
        $this->addMediaCollection('production_testigo_packaging')->singleFile();
        $this->addMediaCollection('production_testigo_folio')->singleFile();
    }
}