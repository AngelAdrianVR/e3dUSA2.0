<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot de una versión de la pre-factura de un folio. Conserva los archivos
 * y la revisión (motivo, evidencia, aceptación, etc.) que corresponden a esa
 * versión aunque después se suba una pre-factura actualizada.
 */
class SaleInvoiceDocumentVersion extends Model
{
    protected $fillable = [
        'sale_invoice_document_id',
        'version_number',
        'status',
        'review_reason',
        'reviewed_at',
        'reviewed_by_name',
        'stamping_requested_at',
        'stamping_requested_by_name',
        'uploaded_at',
        'uploaded_by_name',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'stamping_requested_at' => 'datetime',
        'uploaded_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(SaleInvoiceDocument::class, 'sale_invoice_document_id');
    }
}
