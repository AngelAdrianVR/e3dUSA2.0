<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permite vincular una factura timbrada con la pre-factura que le dio origen.
 * Las facturas sin vínculo se consideran registradas de forma independiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_invoice_documents', function (Blueprint $table) {
            $table->foreignId('pre_invoice_document_id')
                ->nullable()
                ->after('sale_id')
                ->constrained('sale_invoice_documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_invoice_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pre_invoice_document_id');
        });
    }
};
