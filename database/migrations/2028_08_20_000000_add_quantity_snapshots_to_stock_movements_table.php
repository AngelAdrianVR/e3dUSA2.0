<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda la existencia real del almacén antes y después de cada movimiento,
     * para no depender de reconstruir el historial.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('quantity_before', 12, 2)->nullable()->after('quantity_change');
            $table->decimal('quantity_after', 12, 2)->nullable()->after('quantity_before');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn(['quantity_before', 'quantity_after']);
        });
    }
};
