<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * convocatorias.estatus_fuente: lo que dice el listado oficial de la
 * convocatoria («ABIERTA», «PERMANENTE», «CONCLUIDA»…), por ejemplo la
 * columna «Estatus» de www.tecnm.mx/?vista=Convocatorias_Tecnm.
 *
 * Mientras la fuente la marque ABIERTA, el motor no la cierra por fecha:
 * si la fecha leída del PDF ya pasó, la fecha está mal leída (caso real:
 * TecNM «Proyectos … 2027», escaneada, tomó el 7-dic-2026 en lugar del
 * 31-ene-2027). Lo escribe extractor/app/estatus_fuente.py.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('convocatorias', function ($table) {
            $table->string('estatus_fuente', 30)->nullable();
            $table->timestampTz('estatus_fuente_visto_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('convocatorias', function ($table) {
            $table->dropColumn(['estatus_fuente', 'estatus_fuente_visto_en']);
        });
    }
};
