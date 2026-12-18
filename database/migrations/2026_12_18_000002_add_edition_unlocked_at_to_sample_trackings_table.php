<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca temporal que permite editar un seguimiento autorizado después de
 * quitar el candado (eliminando su Orden de Venta vinculada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sample_trackings', function (Blueprint $table) {
            $table->timestamp('edition_unlocked_at')->nullable()->after('authorized_at');
        });
    }

    public function down(): void
    {
        Schema::table('sample_trackings', function (Blueprint $table) {
            $table->dropColumn('edition_unlocked_at');
        });
    }
};
