<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Medallas mensuales del módulo de desempeño: los tres primeros lugares de
 * cada categoría (producción, ventas y diseño) por año y mes. El nombre se
 * guarda como respaldo para conservar el historial aunque la cuenta cambie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('user_name');
            $table->string('category');
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('month');
            $table->unsignedTinyInteger('position');
            $table->unsignedInteger('points')->default(0);
            $table->timestamps();

            $table->unique(['category', 'year', 'month', 'position']);
            $table->index(['year', 'month']);
            $table->index(['user_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_awards');
    }
};
