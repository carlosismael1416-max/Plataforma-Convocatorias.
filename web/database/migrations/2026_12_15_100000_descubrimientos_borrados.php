<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enlaces de Descubrimiento que el motor borró por estar descartados o con
 * puntaje 0 (extractor/app/limpiar_descubrimientos.py). Se recuerda su
 * url_hash para no volver a descubrirlos y evaluarlos en cada ciclo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('descubrimientos_borrados', function (Blueprint $table) {
            $table->string('url_hash', 64)->primary();
            $table->text('titulo')->nullable();
            $table->string('motivo', 120)->nullable();
            $table->timestamp('borrado_en')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('descubrimientos_borrados');
    }
};
