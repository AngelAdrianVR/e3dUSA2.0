<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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

    /**
     * Versiones de la pre-factura, de la más antigua a la más reciente.
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SaleInvoiceDocumentVersion::class)
            ->orderBy('version_number');
    }

    public function latestVersion(): ?SaleInvoiceDocumentVersion
    {
        return $this->versions()
            ->reorder()
            ->orderByDesc('version_number')
            ->first();
    }

    /**
     * Devuelve la versión vigente. Si el documento es anterior al historial de
     * versiones, crea la versión 1 con los datos actuales y le asigna los
     * archivos que aún no tenían versión.
     */
    public function ensureCurrentVersion(): SaleInvoiceDocumentVersion
    {
        $latest = $this->latestVersion();

        if ($latest) {
            $this->tagLegacyMedia($latest);

            return $latest;
        }

        $version = $this->versions()->create([
            'version_number' => 1,
            'status' => $this->status,
            'review_reason' => $this->review_reason,
            'reviewed_at' => $this->reviewed_at,
            'reviewed_by_name' => $this->reviewed_by_name,
            'stamping_requested_at' => $this->stamping_requested_at,
            'stamping_requested_by_name' => $this->stamping_requested_by_name,
            'uploaded_at' => $this->created_at ?? now(),
        ]);

        $this->tagLegacyMedia($version);

        return $version;
    }

    /**
     * Prepara la versión que recibirá una pre-factura recién subida. Si la
     * versión actual ya tiene archivos, crea una nueva versión para conservar
     * la anterior; si está vacía, la reutiliza.
     */
    public function versionForNewPrefactura(?string $uploadedByName = null): SaleInvoiceDocumentVersion
    {
        $latest = $this->latestVersion();

        if (! $latest) {
            $hasLegacyFiles = $this->prefacturaMedia()->isNotEmpty();

            $version = $this->versions()->create([
                'version_number' => 1,
                'status' => $hasLegacyFiles ? $this->status : null,
                'review_reason' => $hasLegacyFiles ? $this->review_reason : null,
                'reviewed_at' => $hasLegacyFiles ? $this->reviewed_at : null,
                'reviewed_by_name' => $hasLegacyFiles ? $this->reviewed_by_name : null,
                'stamping_requested_at' => $hasLegacyFiles ? $this->stamping_requested_at : null,
                'stamping_requested_by_name' => $hasLegacyFiles ? $this->stamping_requested_by_name : null,
                'uploaded_at' => $hasLegacyFiles ? ($this->created_at ?? now()) : now(),
                'uploaded_by_name' => $hasLegacyFiles ? null : $uploadedByName,
            ]);

            $this->tagLegacyMedia($version);

            if (! $hasLegacyFiles) {
                return $version;
            }

            $latest = $version;
        } else {
            $this->tagLegacyMedia($latest);
        }

        if ($this->versionHasPrefacturaFiles($latest)) {
            return $this->versions()->create([
                'version_number' => ((int) $this->versions()->max('version_number')) + 1,
                'uploaded_at' => now(),
                'uploaded_by_name' => $uploadedByName,
            ]);
        }

        $latest->update([
            'status' => null,
            'review_reason' => null,
            'reviewed_at' => null,
            'reviewed_by_name' => null,
            'stamping_requested_at' => null,
            'stamping_requested_by_name' => null,
            'uploaded_at' => now(),
            'uploaded_by_name' => $uploadedByName,
        ]);

        return $latest;
    }

    private function versionHasPrefacturaFiles(SaleInvoiceDocumentVersion $version): bool
    {
        return $this->prefacturaMedia(['pre_invoice_pdf'])
            ->contains(fn ($file) => (int) ($file->custom_properties['version_id'] ?? 0) === (int) $version->id);
    }

    private function prefacturaMedia(array $collections = ['pre_invoice_pdf', 'pre_invoice_xml']): Collection
    {
        $sale = $this->sale;

        if (! $sale) {
            return collect();
        }

        return $sale->media()
            ->whereIn('collection_name', $collections)
            ->get()
            ->filter(fn ($file) => ($file->custom_properties['folio'] ?? null) === $this->folio);
    }

    private function tagLegacyMedia(SaleInvoiceDocumentVersion $version): void
    {
        $sale = $this->sale;

        if (! $sale || ! $this->isPreInvoice()) {
            return;
        }

        $sale->media()
            ->whereIn('collection_name', ['pre_invoice_pdf', 'pre_invoice_xml', 'pre_invoice_review_evidence'])
            ->get()
            ->filter(fn ($file) => ($file->custom_properties['folio'] ?? null) === $this->folio
                && empty($file->custom_properties['version_id']))
            ->each(fn ($file) => $file->update([
                'custom_properties' => array_merge($file->custom_properties ?? [], [
                    'version_id' => $version->id,
                    'version_number' => $version->version_number,
                ]),
            ]));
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
