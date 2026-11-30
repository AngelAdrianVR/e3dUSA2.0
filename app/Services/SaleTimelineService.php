<?php

namespace App\Services;

use App\Models\InvoiceCancellationRequest;
use App\Models\ProductExchange;
use App\Models\Production;
use App\Models\ProductionLog;
use App\Models\Sale;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Models\Audit;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Compila la línea de tiempo de una orden de venta a partir de los registros
 * que ya existen en el sistema: auditorías, logs de producción, archivos
 * cargados, revisiones de pre-factura y cambios de producto.
 */
class SaleTimelineService
{
    private const MEDIA_LABELS = [
        'oce_media' => ['type' => 'files', 'title' => 'Archivo de OCE adjuntado'],
        'pre_invoice_pdf' => ['type' => 'billing', 'title' => 'Pre-factura (PDF) subida'],
        'pre_invoice_xml' => ['type' => 'billing', 'title' => 'Pre-factura (XML) subida'],
        'invoice_pdf' => ['type' => 'billing', 'title' => 'Factura timbrada (PDF) subida'],
        'invoice_xml' => ['type' => 'billing', 'title' => 'Factura timbrada (XML) subida'],
        'pre_invoice_review_evidence' => ['type' => 'review', 'title' => 'Evidencia de revisión de pre-factura'],
        'request_evidence' => ['type' => 'warning', 'title' => 'Evidencia de solicitud de cancelación'],
        'cancellation_evidence' => ['type' => 'review', 'title' => 'Evidencia de cancelación de factura'],
        'shipment-evidence' => ['type' => 'shipment', 'title' => 'Evidencia de salida de mercancía'],
        'shipment-received-evidence' => ['type' => 'evidence', 'title' => 'Evidencia de producto recibido'],
        'production_testigo_product' => ['type' => 'evidence', 'title' => 'Testigo: imagen del producto'],
        'production_testigo_packaging' => ['type' => 'evidence', 'title' => 'Testigo: producto empacado (caja abierta)'],
        'production_testigo_folio' => ['type' => 'evidence', 'title' => 'Testigo: folio de producción'],
        'evidence' => ['type' => 'change', 'title' => 'Evidencia de cambio de producto'],
    ];

    public function forSale(Sale $sale): Collection
    {
        $sale->loadMissing([
            'productions.saleProduct.product:id,name,code',
            'shipments:id,sale_id,status,shipping_company,tracking_guide',
            'invoiceDocuments',
            'cancellationRequests',
        ]);

        $productionIds = $sale->productions->pluck('id')->all();
        $shipmentIds = $sale->shipments->pluck('id')->all();
        $cancellationIds = $sale->cancellationRequests->pluck('id')->all();

        $productionProducts = $sale->productions->mapWithKeys(fn (Production $production) => [
            $production->id => $production->saleProduct?->product?->name,
        ]);

        $audits = Audit::query()
            ->where(function ($query) use ($sale, $productionIds, $shipmentIds) {
                $query->where(function ($q) use ($sale) {
                    $q->where('auditable_type', Sale::class)->where('auditable_id', $sale->id);
                })->orWhere(function ($q) use ($productionIds) {
                    $q->where('auditable_type', Production::class)->whereIn('auditable_id', $productionIds);
                })->orWhere(function ($q) use ($shipmentIds) {
                    $q->where('auditable_type', Shipment::class)->whereIn('auditable_id', $shipmentIds);
                });
            })
            ->orderBy('created_at')
            ->get();

        $exchanges = ProductExchange::query()
            ->where('sale_id', $sale->id)
            ->with(['user:id,name', 'returnedProduct:id,name', 'newProduct:id,name'])
            ->get();

        $exchangeIds = $exchanges->pluck('id')->all();

        $media = Media::query()
            ->where(function ($query) use ($sale, $shipmentIds, $exchangeIds, $cancellationIds) {
                $query->where(function ($q) use ($sale) {
                    $q->where('model_type', Sale::class)->where('model_id', $sale->id);
                })->orWhere(function ($q) use ($shipmentIds) {
                    $q->where('model_type', Shipment::class)->whereIn('model_id', $shipmentIds);
                })->orWhere(function ($q) use ($exchangeIds) {
                    $q->where('model_type', ProductExchange::class)->whereIn('model_id', $exchangeIds);
                })->orWhere(function ($q) use ($cancellationIds) {
                    $q->where('model_type', InvoiceCancellationRequest::class)->whereIn('model_id', $cancellationIds);
                });
            })
            ->orderBy('created_at')
            ->get();

        $productionLogs = ProductionLog::query()
            ->whereIn('production_id', $productionIds)
            ->with('user:id,name')
            ->get();

        $userIds = collect()
            ->merge($audits->pluck('user_id'))
            ->merge($productionLogs->pluck('user_id'))
            ->merge($exchanges->pluck('user_id'))
            ->merge($media->map(fn (Media $file) => $file->custom_properties['uploaded_by_id'] ?? null))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $userNames = User::query()->whereIn('id', $userIds)->pluck('name', 'id');

        $resolveUser = function ($id = null, ?string $name = null) use ($userNames): string {
            if (filled($name)) {
                return $name;
            }

            return $id && $userNames->has($id) ? $userNames->get($id) : 'No registrado';
        };

        $events = collect();
        // Folios ya reportados por las auditorías, para no duplicar el evento de
        // creación cuando el documento se generó en la misma operación.
        $registeredFolios = ['pre_invoice' => [], 'invoice' => []];

        foreach ($audits as $audit) {
            $user = $resolveUser($audit->user_id);
            $createdAt = $audit->created_at?->toIso8601String();

            if ($audit->auditable_type === Sale::class) {
                $this->mapSaleAudit($events, $audit, $user, $createdAt, $registeredFolios);
            } elseif ($audit->auditable_type === Production::class) {
                $product = $productionProducts[$audit->auditable_id] ?? 'Producto';
                $this->mapProductionAudit($events, $audit, $product, $user, $createdAt);
            } elseif ($audit->auditable_type === Shipment::class) {
                $this->mapShipmentAudit($events, $audit, $user, $createdAt);
            }
        }

        foreach ($productionLogs as $log) {
            $labels = [
                'pausa' => ['type' => 'production', 'title' => 'Tarea de producción pausada'],
                'reanudacion' => ['type' => 'production', 'title' => 'Tarea de producción reanudada'],
                'progreso' => ['type' => 'production', 'title' => 'Tarea de producción finalizada'],
                'alerta' => ['type' => 'warning', 'title' => 'Falta de material reportada'],
            ];

            $label = $labels[$log->type] ?? ['type' => 'production', 'title' => 'Actividad de producción'];

            $events->push($this->event(
                'production-log-' . $log->id,
                $label['type'],
                $label['title'],
                $log->notes,
                $resolveUser($log->user_id, $log->user?->name),
                $log->created_at?->toIso8601String()
            ));
        }

        foreach ($media as $file) {
            $label = self::MEDIA_LABELS[$file->collection_name] ?? null;

            if (! $label) {
                continue;
            }

            $properties = $file->custom_properties ?? [];
            $description = filled($properties['folio'] ?? null)
                ? 'Folio ' . $properties['folio'] . ' · ' . $file->file_name
                : $file->file_name;

            $events->push($this->event(
                'media-' . $file->id,
                $label['type'],
                $label['title'],
                $description,
                $resolveUser($properties['uploaded_by_id'] ?? null, $properties['uploaded_by_name'] ?? null),
                $file->created_at?->toIso8601String()
            ));
        }

        foreach ($sale->invoiceDocuments as $document) {
            $documentLabel = $document->type === 'pre_invoice' ? 'pre-factura' : 'factura';
            $folioDescription = 'Folio ' . $document->folio;

            // Folios registrados sin una auditoría asociada (por ejemplo, cuando
            // se agregaron desde el modal de detalles de facturación).
            if (! isset($registeredFolios[$document->type][$document->folio])) {
                $events->push($this->event(
                    'invoice-document-' . $document->id . '-created',
                    'billing',
                    'Folio de ' . $documentLabel . ' registrado',
                    $folioDescription,
                    'No registrado',
                    $document->created_at?->toIso8601String()
                ));
            }

            if ($document->stamping_requested_at) {
                $events->push($this->event(
                    'invoice-document-' . $document->id . '-stamping',
                    'review',
                    'Solicitud de timbrado',
                    $folioDescription,
                    $resolveUser(null, $document->stamping_requested_by_name),
                    $document->stamping_requested_at?->toIso8601String()
                ));
            } elseif ($document->reviewed_at && $document->status) {
                $reviewEvents = [
                    'Aceptada' => ['type' => 'review', 'title' => 'Pre-factura aceptada'],
                    'Rechazada' => ['type' => 'warning', 'title' => 'Pre-factura rechazada'],
                    'Cambios solicitados' => ['type' => 'warning', 'title' => 'Cambios solicitados a la pre-factura'],
                ];

                if (isset($reviewEvents[$document->status])) {
                    $review = $reviewEvents[$document->status];
                    $description = $folioDescription;

                    if ($document->status === 'Cambios solicitados' && filled($document->review_reason)) {
                        $description .= ' · Motivo: ' . $document->review_reason;
                    }

                    $events->push($this->event(
                        'invoice-document-' . $document->id . '-review',
                        $review['type'],
                        $review['title'],
                        $description,
                        $resolveUser(null, $document->reviewed_by_name),
                        $document->reviewed_at?->toIso8601String()
                    ));
                }
            }
        }

        foreach ($sale->cancellationRequests as $cancellation) {
            $requestDescription = 'Folio ' . $cancellation->folio . ' · Motivo: ' . $cancellation->reason_label;

            if (filled($cancellation->replacement_folio)) {
                $requestDescription .= ' · Sustituida por: ' . $cancellation->replacement_folio;
            }

            if (filled($cancellation->cte)) {
                $requestDescription .= ' · CTE: ' . $cancellation->cte;
            }

            if (filled($cancellation->notes)) {
                $requestDescription .= ' · ' . $cancellation->notes;
            }

            $events->push($this->event(
                'invoice-cancellation-' . $cancellation->id . '-requested',
                'warning',
                'Solicitud de cancelación de factura',
                $requestDescription,
                $resolveUser($cancellation->requested_by_id, $cancellation->requested_by_name),
                $cancellation->requested_at?->toIso8601String()
            ));

            if ($cancellation->processed_at) {
                $completedDescription = 'Folio ' . $cancellation->folio . ' cancelado · Sustituida por: '
                    . ($cancellation->replacement_folio ?: 'N/A');

                if (filled($cancellation->processing_notes)) {
                    $completedDescription .= ' · ' . $cancellation->processing_notes;
                }

                $events->push($this->event(
                    'invoice-cancellation-' . $cancellation->id . '-completed',
                    'review',
                    'Cancelación de factura completada',
                    $completedDescription,
                    $resolveUser($cancellation->processed_by_id, $cancellation->processed_by_name),
                    $cancellation->processed_at?->toIso8601String()
                ));
            }
        }

        foreach ($exchanges as $exchange) {
            $description = $exchange->reason;

            if ($exchange->returnedProduct && $exchange->newProduct) {
                $description = trim(($description ? $description . ' · ' : '') .
                    'Cambio de ' . $exchange->returnedProduct->name . ' por ' . $exchange->newProduct->name);
            }

            $events->push($this->event(
                'product-exchange-' . $exchange->id,
                'change',
                'Cambio de producto registrado',
                $description,
                $resolveUser($exchange->user_id, $exchange->user?->name),
                $exchange->created_at?->toIso8601String()
            ));
        }

        return $events->sortByDesc('created_at')->values();
    }

    private function mapSaleAudit(
        Collection $events,
        Audit $audit,
        string $user,
        ?string $createdAt,
        array &$registeredFolios
    ): void {
        if ($audit->event === 'created') {
            $events->push($this->event(
                'sale-audit-' . $audit->id,
                'sale',
                'Orden de venta creada',
                'Se registró la orden en el sistema.',
                $user,
                $createdAt
            ));

            return;
        }

        if ($audit->event === 'deleted') {
            $events->push($this->event(
                'sale-audit-' . $audit->id,
                'warning',
                'Orden de venta eliminada',
                null,
                $user,
                $createdAt
            ));

            return;
        }

        $modified = $audit->getModified();
        $statusChanged = array_key_exists('pre_invoice_status', $modified);
        $folioChanged = array_key_exists('pre_invoice_folio', $modified)
            || array_key_exists('stamped_invoice_folio', $modified);
        $authorizedChanged = array_key_exists('authorized_at', $modified);

        foreach ($modified as $field => $change) {
            $old = $change['old'] ?? null;
            $new = $change['new'] ?? null;

            switch ($field) {
                case 'status':
                    // La autorización ya genera su propio evento.
                    if ($authorizedChanged && $new === 'Autorizada') {
                        break;
                    }

                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-status',
                        'sale',
                        'Estatus de la orden actualizado',
                        $this->transition($old, $new),
                        $user,
                        $createdAt
                    ));
                    break;

                case 'billing_status':
                    // El cambio de folio ya describe el movimiento de facturación.
                    if ($folioChanged) {
                        break;
                    }

                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-billing-status',
                        'billing',
                        'Estatus de facturación actualizado',
                        $this->transition($old, $new),
                        $user,
                        $createdAt
                    ));
                    break;

                case 'pre_invoice_folio':
                    $this->rememberFolios($registeredFolios, 'pre_invoice', $new);

                    $title = filled($old)
                        ? (filled($new) ? 'Folios de pre-factura actualizados' : 'Folio de pre-factura eliminado')
                        : 'Folio de pre-factura registrado';

                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-pre-invoice',
                        'billing',
                        $title,
                        filled($new) ? 'Folio(s): ' . $new : null,
                        $user,
                        $createdAt
                    ));
                    break;

                case 'stamped_invoice_folio':
                    $this->rememberFolios($registeredFolios, 'invoice', $new);

                    $title = filled($old)
                        ? (filled($new) ? 'Folios de factura timbrada actualizados' : 'Folio de factura timbrada eliminado')
                        : 'Folio de factura timbrada registrado';

                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-stamped-invoice',
                        'billing',
                        $title,
                        filled($new) ? 'Folio(s): ' . $new : null,
                        $user,
                        $createdAt
                    ));
                    break;

                case 'pre_invoice_status':
                    $statusEvents = [
                        'Aceptada' => ['type' => 'review', 'title' => 'Pre-factura aceptada'],
                        'Rechazada' => ['type' => 'warning', 'title' => 'Pre-factura rechazada'],
                        'Cambios solicitados' => ['type' => 'warning', 'title' => 'Cambios solicitados a la pre-factura'],
                        'Timbrado solicitado' => ['type' => 'review', 'title' => 'Solicitud de timbrado'],
                    ];

                    if (! isset($statusEvents[$new])) {
                        break;
                    }

                    $reason = $modified['pre_invoice_review_reason']['new'] ?? null;
                    $description = $new === 'Cambios solicitados' && filled($reason)
                        ? 'Motivo: ' . $reason
                        : null;

                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-pre-invoice-status',
                        $statusEvents[$new]['type'],
                        $statusEvents[$new]['title'],
                        $description,
                        $user,
                        $createdAt
                    ));
                    break;

                case 'pre_invoice_review_reason':
                    if ($statusChanged || blank($new)) {
                        break;
                    }

                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-pre-invoice-reason',
                        'review',
                        'Motivo de revisión de pre-factura actualizado',
                        $new,
                        $user,
                        $createdAt
                    ));
                    break;

                case 'authorized_at':
                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-authorized',
                        'sale',
                        filled($new) ? 'Orden autorizada' : 'Autorización de la orden retirada',
                        filled($new) ? null : 'La orden quedó editable.',
                        $user,
                        $createdAt
                    ));
                    break;

                case 'is_high_priority':
                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-priority',
                        'warning',
                        'Prioridad de la orden actualizada',
                        $new ? 'Alta prioridad' : 'Prioridad normal',
                        $user,
                        $createdAt
                    ));
                    break;

                case 'promise_date':
                    $events->push($this->event(
                        'sale-audit-' . $audit->id . '-promise-date',
                        'sale',
                        'Fecha promesa de embarque actualizada',
                        filled($new) ? $new : 'Sin fecha promesa',
                        $user,
                        $createdAt
                    ));
                    break;
            }
        }
    }

    private function mapProductionAudit(
        Collection $events,
        Audit $audit,
        string $product,
        string $user,
        ?string $createdAt
    ): void {
        if ($audit->event === 'created') {
            $quantity = $audit->new_values['quantity_to_produce'] ?? null;
            $description = $product;

            if ($quantity !== null) {
                $description .= ' · Cantidad a producir: ' . $quantity;
            }

            $events->push($this->event(
                'production-audit-' . $audit->id,
                'production',
                'Orden de producción creada',
                $description,
                $user,
                $createdAt
            ));

            return;
        }

        if ($audit->event === 'deleted') {
            $events->push($this->event(
                'production-audit-' . $audit->id,
                'warning',
                'Orden de producción eliminada',
                $product,
                $user,
                $createdAt
            ));

            return;
        }

        $modified = $audit->getModified();
        $statusChanged = array_key_exists('status', $modified);
        $baseDescription = $product;

        if ($statusChanged) {
            $status = $modified['status']['new'];
            $statusTitles = [
                'En Proceso' => 'Producción iniciada',
                'Pausada' => 'Producción pausada',
                'Terminada' => 'Producción finalizada',
                'Sin material' => 'Producción sin material',
            ];

            $events->push($this->event(
                'production-audit-' . $audit->id . '-status',
                $status === 'Sin material' ? 'warning' : 'production',
                $statusTitles[$status] ?? 'Estatus de producción actualizado',
                $baseDescription . ' · ' . $this->transition($modified['status']['old'] ?? null, $status),
                $user,
                $createdAt
            ));
        }

        if (! $statusChanged && array_key_exists('started_at', $modified) && filled($modified['started_at']['new'])) {
            $events->push($this->event(
                'production-audit-' . $audit->id . '-started',
                'production',
                'Producción iniciada',
                $baseDescription,
                $user,
                $createdAt
            ));
        }

        if (! $statusChanged && array_key_exists('finished_at', $modified) && filled($modified['finished_at']['new'])) {
            $events->push($this->event(
                'production-audit-' . $audit->id . '-finished',
                'production',
                'Producción finalizada',
                $baseDescription,
                $user,
                $createdAt
            ));
        }

        if (array_key_exists('estimated_finish_at', $modified) || array_key_exists('estimated_finish_note', $modified)) {
            $date = $modified['estimated_finish_at']['new'] ?? null;
            $note = $modified['estimated_finish_note']['new'] ?? null;
            $parts = array_filter([
                filled($date) ? 'Fecha: ' . $date : null,
                filled($note) ? 'Nota: ' . $note : null,
            ]);

            $events->push($this->event(
                'production-audit-' . $audit->id . '-estimated-finish',
                'production',
                'Fecha tentativa de producción actualizada',
                $baseDescription . ($parts ? ' · ' . implode(' · ', $parts) : ''),
                $user,
                $createdAt
            ));
        }

        if (array_key_exists('scrap', $modified)) {
            $events->push($this->event(
                'production-audit-' . $audit->id . '-scrap',
                'warning',
                'Merma de producción registrada',
                $baseDescription . ' · Cantidad: ' . ($modified['scrap']['new'] ?? 0),
                $user,
                $createdAt
            ));
        }
    }

    private function mapShipmentAudit(Collection $events, Audit $audit, string $user, ?string $createdAt): void
    {
        if ($audit->event === 'created') {
            $company = $audit->new_values['shipping_company'] ?? null;

            $events->push($this->event(
                'shipment-audit-' . $audit->id,
                'shipment',
                'Parcialidad de envío creada',
                filled($company) ? 'Paquetería: ' . $company : 'Envío de mercancía',
                $user,
                $createdAt
            ));

            return;
        }

        if ($audit->event === 'deleted') {
            $events->push($this->event(
                'shipment-audit-' . $audit->id,
                'warning',
                'Parcialidad de envío eliminada',
                null,
                $user,
                $createdAt
            ));

            return;
        }

        $modified = $audit->getModified();

        if (array_key_exists('status', $modified)) {
            $status = $modified['status']['new'];

            $events->push($this->event(
                'shipment-audit-' . $audit->id . '-status',
                'shipment',
                $status === 'Enviado' ? 'Producto enviado' : 'Estatus de envío actualizado',
                $this->transition($modified['status']['old'] ?? null, $status),
                $user,
                $createdAt
            ));
        }

        if (array_key_exists('sent_at', $modified) && filled($modified['sent_at']['new'])) {
            $events->push($this->event(
                'shipment-audit-' . $audit->id . '-sent-at',
                'shipment',
                'Fecha de envío registrada',
                $modified['sent_at']['new'],
                $user,
                $createdAt
            ));
        }

        if (array_key_exists('tracking_guide', $modified) || array_key_exists('shipping_company', $modified)) {
            $guide = $modified['tracking_guide']['new'] ?? null;
            $company = $modified['shipping_company']['new'] ?? null;
            $parts = array_filter([
                filled($company) ? 'Paquetería: ' . $company : null,
                filled($guide) ? 'Guía: ' . $guide : null,
            ]);

            $events->push($this->event(
                'shipment-audit-' . $audit->id . '-tracking',
                'shipment',
                'Guía de rastreo actualizada',
                $parts ? implode(' · ', $parts) : null,
                $user,
                $createdAt
            ));
        }

        if (array_key_exists('notes', $modified)) {
            $events->push($this->event(
                'shipment-audit-' . $audit->id . '-notes',
                'shipment',
                'Notas de envío actualizadas',
                $modified['notes']['new'] ?? null,
                $user,
                $createdAt
            ));
        }
    }

    private function rememberFolios(array &$registeredFolios, string $type, $value): void
    {
        collect(explode(',', (string) $value))
            ->map(fn ($folio) => trim($folio))
            ->filter()
            ->each(function ($folio) use (&$registeredFolios, $type) {
                $registeredFolios[$type][$folio] = true;
            });
    }

    private function transition($old, $new): string
    {
        return (filled($old) ? $old : 'Sin estatus') . ' → ' . (filled($new) ? $new : 'Sin estatus');
    }

    private function event(
        string $id,
        string $type,
        string $title,
        ?string $description,
        ?string $user,
        ?string $createdAt
    ): array {
        return [
            'id' => $id,
            'type' => $type,
            'title' => $title,
            'description' => $description,
            'user' => $user ?: 'Sistema',
            'created_at' => $createdAt,
        ];
    }
}
