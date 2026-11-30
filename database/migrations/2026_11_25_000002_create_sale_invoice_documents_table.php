<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una orden puede tener varias pre-facturas y varias facturas timbradas.
 * Cada folio registrado se representa como un documento independiente para
 * vincularle sus archivos y su propio estado de revisión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_invoice_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['pre_invoice', 'invoice']);
            $table->string('folio');
            $table->string('status')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by_name')->nullable();
            $table->timestamp('stamping_requested_at')->nullable();
            $table->string('stamping_requested_by_name')->nullable();
            $table->timestamps();

            $table->unique(['sale_id', 'type', 'folio']);
        });

        $now = now();
        $sales = DB::table('sales')
            ->select('id', 'pre_invoice_folio', 'stamped_invoice_folio')
            ->get();

        foreach ($sales as $sale) {
            $foliosByType = [
                'pre_invoice' => $this->splitFolios($sale->pre_invoice_folio),
                'invoice' => $this->splitFolios($sale->stamped_invoice_folio),
            ];

            foreach ($foliosByType as $type => $folios) {
                foreach ($folios as $folio) {
                    DB::table('sale_invoice_documents')->insertOrIgnore([
                        'sale_id' => $sale->id,
                        'type' => $type,
                        'folio' => $folio,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // A los archivos existentes se les asigna el folio cuando la orden
            // solamente tiene uno de ese tipo; si hay varios quedan como "sin folio".
            $this->linkLegacyMedia($sale->id, 'pre_invoice', $foliosByType['pre_invoice']);
            $this->linkLegacyMedia($sale->id, 'invoice', $foliosByType['invoice']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_invoice_documents');
    }

    private function splitFolios(?string $value): array
    {
        if (!$value) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($folio) => trim($folio),
            explode(',', $value)
        ))));
    }

    private function linkLegacyMedia(int $saleId, string $type, array $folios): void
    {
        if (count($folios) !== 1) {
            return;
        }

        $collections = $type === 'pre_invoice'
            ? ['pre_invoice_pdf', 'pre_invoice_xml']
            : ['invoice_pdf', 'invoice_xml'];

        $morph = (new \App\Models\Sale())->getMorphClass();

        $media = DB::table('media')
            ->where('model_type', $morph)
            ->where('model_id', $saleId)
            ->whereIn('collection_name', $collections)
            ->get();

        foreach ($media as $file) {
            $properties = json_decode($file->custom_properties ?: '{}', true) ?: [];
            if (!empty($properties['folio'])) {
                continue;
            }

            $properties['folio'] = $folios[0];
            $properties['document_type'] = $type;

            DB::table('media')->where('id', $file->id)->update([
                'custom_properties' => json_encode($properties),
            ]);
        }
    }
};
