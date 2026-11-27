<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca las facturas registradas explícitamente sin pre-factura para que no se
 * emparejen por orden con las pre-facturas existentes (compatibilidad legacy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_invoice_documents', function (Blueprint $table) {
            $table->boolean('is_independent')
                ->default(false)
                ->after('pre_invoice_document_id');
        });
    }

    public function down(): void
    {
        Schema::table('sale_invoice_documents', function (Blueprint $table) {
            $table->dropColumn('is_independent');
        });
    }
};
