<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de versiones de una pre-factura. Cada folio conserva todas las
 * versiones que se han cargado, con la revisión (motivo, evidencia, etc.) que
 * corresponde a cada una.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_invoice_document_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_invoice_document_id');
            $table->unsignedInteger('version_number');
            $table->string('status')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by_name')->nullable();
            $table->timestamp('stamping_requested_at')->nullable();
            $table->string('stamping_requested_by_name')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->string('uploaded_by_name')->nullable();
            $table->timestamps();

            $table->foreign('sale_invoice_document_id', 'sale_inv_doc_versions_doc_fk')
                ->references('id')
                ->on('sale_invoice_documents')
                ->cascadeOnDelete();
            $table->unique(['sale_invoice_document_id', 'version_number'], 'sale_inv_doc_versions_unique');
        });

        $now = now();
        $morph = (new \App\Models\Sale())->getMorphClass();

        $documents = DB::table('sale_invoice_documents')
            ->where('type', 'pre_invoice')
            ->orderBy('id')
            ->get();

        foreach ($documents as $document) {
            $mediaRows = DB::table('media')
                ->where('model_type', $morph)
                ->where('model_id', $document->sale_id)
                ->whereIn('collection_name', ['pre_invoice_pdf', 'pre_invoice_xml', 'pre_invoice_review_evidence'])
                ->orderBy('id')
                ->get()
                ->filter(function ($media) use ($document) {
                    $properties = json_decode($media->custom_properties ?: '{}', true) ?: [];

                    return ($properties['folio'] ?? null) === $document->folio;
                })
                ->values();

            $hasReview = $document->status !== null
                || $document->review_reason !== null
                || $document->reviewed_at !== null
                || $document->stamping_requested_at !== null;

            if ($mediaRows->isEmpty() && ! $hasReview) {
                continue;
            }

            $firstProperties = $mediaRows->isNotEmpty()
                ? (json_decode($mediaRows->first()->custom_properties ?: '{}', true) ?: [])
                : [];

            $versionId = DB::table('sale_invoice_document_versions')->insertGetId([
                'sale_invoice_document_id' => $document->id,
                'version_number' => 1,
                'status' => $document->status,
                'review_reason' => $document->review_reason,
                'reviewed_at' => $document->reviewed_at,
                'reviewed_by_name' => $document->reviewed_by_name,
                'stamping_requested_at' => $document->stamping_requested_at,
                'stamping_requested_by_name' => $document->stamping_requested_by_name,
                'uploaded_at' => $mediaRows->isNotEmpty() ? $mediaRows->first()->created_at : $document->created_at,
                'uploaded_by_name' => $firstProperties['uploaded_by_name'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($mediaRows as $media) {
                $properties = json_decode($media->custom_properties ?: '{}', true) ?: [];
                $properties['version_id'] = $versionId;
                $properties['version_number'] = 1;

                DB::table('media')->where('id', $media->id)->update([
                    'custom_properties' => json_encode($properties),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_invoice_document_versions');
    }
};
