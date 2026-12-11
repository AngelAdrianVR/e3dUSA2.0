<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permite cubrir un adeudo con otro producto (sustitución) en lugar de esperar
     * a que llegue el producto original. Queda el rastro del sustituto para que
     * producción pueda mostrar lo que realmente pasó.
     */
    public function up(): void
    {
        Schema::table('stock_shortages', function (Blueprint $table) {
            $table->foreignId('substitute_product_id')
                ->nullable()
                ->after('product_id')
                ->constrained('products')
                ->nullOnDelete();

            // Piezas del adeudo que se cubrieron con el producto sustituto.
            $table->decimal('substituted_quantity', 10, 2)->default(0)->after('quantity_pending');
            $table->timestamp('substituted_at')->nullable()->after('resolved_at');
            $table->foreignId('substituted_by')->nullable()->after('substituted_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_shortages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('substitute_product_id');
            $table->dropConstrainedForeignId('substituted_by');
            $table->dropColumn(['substituted_quantity', 'substituted_at']);
        });
    }
};
