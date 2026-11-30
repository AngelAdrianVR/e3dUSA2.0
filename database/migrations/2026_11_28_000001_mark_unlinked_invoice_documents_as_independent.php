<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las facturas timbradas sin pre-factura vinculada son independientes: no deben
 * emparejarse por orden con una pre-factura existente. Alinea los registros
 * creados desde el selector "Folios Factura Timbrada".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sale_invoice_documents')
            ->where('type', 'invoice')
            ->whereNull('pre_invoice_document_id')
            ->update(['is_independent' => true]);
    }

    public function down(): void
    {
        // No se revierte: un folio sin pre-factura sigue siendo independiente.
    }
};
