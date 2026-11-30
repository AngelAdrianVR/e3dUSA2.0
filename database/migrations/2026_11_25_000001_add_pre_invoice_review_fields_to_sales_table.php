<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos para el flujo de revisión de la pre-factura por parte del área de facturación.
 *
 * Estados de `pre_invoice_status`:
 *  - null                 => Sin revisar
 *  - 'Aceptada'           => El cliente aceptó la pre-factura
 *  - 'Rechazada'          => El cliente rechazó la pre-factura
 *  - 'Cambios solicitados'=> El cliente pidió cambios a la pre-factura
 *  - 'Timbrado solicitado'=> Facturación ya solicitó el timbrado
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('pre_invoice_status')->nullable()->after('billing_status');
            $table->text('pre_invoice_review_reason')->nullable()->after('pre_invoice_status');
            $table->timestamp('pre_invoice_reviewed_at')->nullable()->after('pre_invoice_review_reason');
            $table->string('pre_invoice_reviewed_by_name')->nullable()->after('pre_invoice_reviewed_at');
            $table->timestamp('stamping_requested_at')->nullable()->after('pre_invoice_reviewed_by_name');
            $table->string('stamping_requested_by_name')->nullable()->after('stamping_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn([
                'pre_invoice_status',
                'pre_invoice_review_reason',
                'pre_invoice_reviewed_at',
                'pre_invoice_reviewed_by_name',
                'stamping_requested_at',
                'stamping_requested_by_name',
            ]);
        });
    }
};
