<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class InvoiceCancellationRequest extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const STATUS_PENDING = 'Pendiente';
    public const STATUS_COMPLETED = 'Cancelada';

    public const REASONS = [
        'FP' => 'Cambio de forma de pago PUE o PPD',
        'CU' => 'Cambio de uso de CFDI',
        'RS' => 'Cambio de razón social',
        'EC' => 'Error en clave, descripción o monto',
    ];

    protected $fillable = [
        'sale_id',
        'sale_invoice_document_id',
        'folio',
        'cte',
        'replacement_folio',
        'reason_code',
        'notes',
        'status',
        'requested_by_id',
        'requested_by_name',
        'requested_at',
        'processed_by_id',
        'processed_by_name',
        'processed_at',
        'processing_notes',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    protected $appends = ['reason_label'];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Factura timbrada que se solicita cancelar.
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SaleInvoiceDocument::class, 'sale_invoice_document_id');
    }

    public function getReasonLabelAttribute(): string
    {
        return self::REASONS[$this->reason_code] ?? (string) $this->reason_code;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function registerMediaCollections(): void
    {
        // Evidencia enviada por el vendedor (captura de WhatsApp/correo).
        $this->addMediaCollection('request_evidence');

        // Evidencia de que la cancelación ya se realizó ante el SAT.
        $this->addMediaCollection('cancellation_evidence');
    }
}
