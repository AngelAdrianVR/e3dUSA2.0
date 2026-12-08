<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Documento de facturación de una orden: una pre-factura o una factura
 * timbrada identificada por su folio. Los archivos PDF/XML y la evidencia de
 * revisión se guardan en la orden con el folio en `custom_properties`.
 */
class SaleInvoiceDocument extends Model
{
    public const TYPE_PRE_INVOICE = 'pre_invoice';
    public const TYPE_INVOICE = 'invoice';

    public const STATUS_ACCEPTED = 'Aceptada';
    public const STATUS_REJECTED = 'Rechazada';
    public const STATUS_CHANGES_REQUESTED = 'Cambios solicitados';
    public const STATUS_STAMPING_REQUESTED = 'Timbrado solicitado';
    public const STATUS_CANCELLED = 'Cancelada';

    protected $fillable = [
        'sale_id',
        'pre_invoice_document_id',
        'is_independent',
        'type',
        'folio',
        'status',
        'review_reason',
        'reviewed_at',
        'reviewed_by_name',
        'stamping_requested_at',
        'stamping_requested_by_name',
        'delivery_reviewed_at',
        'delivery_reviewed_by_name',
    ];

    protected $casts = [
        'is_independent' => 'boolean',
        'reviewed_at' => 'datetime',
        'stamping_requested_at' => 'datetime',
        'delivery_reviewed_at' => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Pre-factura a la que pertenece esta factura timbrada (si se vinculó).
     */
    public function preInvoiceDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pre_invoice_document_id');
    }

    /**
     * Facturas timbradas que se desprenden de esta pre-factura.
     */
    public function invoiceDocuments(): HasMany
    {
        return $this->hasMany(self::class, 'pre_invoice_document_id');
    }

    public function isPreInvoice(): bool
    {
        return $this->type === self::TYPE_PRE_INVOICE;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Indica si el vendedor ya confirmó que la factura fue entregada y es correcta.
     */
    public function isDeliveryReviewed(): bool
    {
        return $this->delivery_reviewed_at !== null;
    }
}
