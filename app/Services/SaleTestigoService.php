<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Administra las imágenes de testigo de producción de una orden: producto,
 * producto empacado con caja abierta y folio de producción.
 */
class SaleTestigoService
{
    public const COLLECTIONS = [
        'product' => 'production_testigo_product',
        'packaging' => 'production_testigo_packaging',
        'folio' => 'production_testigo_folio',
    ];

    public function store(Sale $sale, string $type, UploadedFile $image, ?User $user): Media
    {
        return $sale->addMedia($image)
            ->withCustomProperties([
                'uploaded_by_id' => $user?->id,
                'uploaded_by_name' => $user?->name,
            ])
            ->toMediaCollection(self::COLLECTIONS[$type]);
    }

    public function destroy(Sale $sale, int $mediaId): void
    {
        $sale->media()
            ->whereKey($mediaId)
            ->whereIn('collection_name', array_values(self::COLLECTIONS))
            ->firstOrFail()
            ->delete();
    }
}
