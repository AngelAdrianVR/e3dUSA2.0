<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Confirmación del vendedor de que la factura timbrada ya fue entregada al
 * cliente y sus datos son correctos. Mientras no se registre, la factura se
 * muestra como pendiente de revisión en el dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_invoice_documents', function (Blueprint $table) {
            $table->timestamp('delivery_reviewed_at')->nullable()->after('stamping_requested_by_name');
            $table->string('delivery_reviewed_by_name')->nullable()->after('delivery_reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('sale_invoice_documents', function (Blueprint $table) {
            $table->dropColumn(['delivery_reviewed_at', 'delivery_reviewed_by_name']);
        });
    }
};
