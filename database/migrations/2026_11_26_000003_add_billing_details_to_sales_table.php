<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Estatus de la orden de compra externa: NO MANEJA OC / EN ESPERA DE OC / ENTREGA OC VS FACTURA
            $table->string('oce_status')->nullable()->after('oce_name');
            // Texto que debe aparecer exclusivamente en el pie de la factura.
            $table->text('invoice_footer')->nullable()->after('notes');
            // Observaciones internas de facturación (ej. "El cliente quiere 2 facturas").
            $table->text('invoice_observations')->nullable()->after('invoice_footer');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['oce_status', 'invoice_footer', 'invoice_observations']);
        });
    }
};
