<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes de cancelación de facturas timbradas. El vendedor captura el
 * motivo y la evidencia del cliente; facturación sube los archivos de la
 * factura que sustituye a la cancelada y la evidencia de la cancelación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_cancellation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_invoice_document_id')
                ->nullable()
                ->constrained('sale_invoice_documents')
                ->nullOnDelete();
            $table->string('folio');
            $table->string('cte')->nullable();
            $table->string('replacement_folio')->nullable();
            $table->string('reason_code', 2);
            $table->text('notes')->nullable();
            $table->string('status')->default('Pendiente');
            $table->unsignedBigInteger('requested_by_id')->nullable();
            $table->string('requested_by_name')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->unsignedBigInteger('processed_by_id')->nullable();
            $table->string('processed_by_name')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->text('processing_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_cancellation_requests');
    }
};
