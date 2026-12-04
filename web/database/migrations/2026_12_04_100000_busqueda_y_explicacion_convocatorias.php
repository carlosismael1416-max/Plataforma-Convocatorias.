<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - convocatorias.clasificacion_motivo: por qué el motor le dio su tipo,
 *   su audiencia y su categoría (lo ve el administrador al revisar).
 * - convocatorias.busqueda: texto en español sin acentos (título, objetivo
 *   y descripción) para buscar «investigacion» o «becas» y encontrar
 *   «Investigación» o «beca». Se calcula sola (columna generada).
 * - Índice parcial de las convocatorias publicadas (las que ve el docente).
 * - fuentes.huella_listado: el motor se salta una fuente si su listado no
 *   cambió desde la última lectura completa (extractor/app/huella_fuente.py).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('convocatorias', function ($table) {
            $table->jsonb('clasificacion_motivo')->nullable();
        });

        Schema::table('fuentes', function ($table) {
            $table->string('huella_listado', 64)->nullable();
            $table->timestampTz('huella_lectura_completa_en')->nullable();
        });

        // unaccent es una extensión «de confianza»: la puede activar el
        // dueño de la base sin ser superusuario.
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');

        // unaccent() no es IMMUTABLE; envuelta con el diccionario explícito
        // sí puede usarse en una columna generada y en índices.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION itsva_sin_acentos(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE convocatorias ADD COLUMN busqueda tsvector
            GENERATED ALWAYS AS (
                setweight(to_tsvector('spanish', itsva_sin_acentos(COALESCE(titulo, ''))), 'A')
                || setweight(to_tsvector('spanish', itsva_sin_acentos(LEFT(COALESCE(objetivo, ''), 20000))), 'B')
                || setweight(to_tsvector('spanish', itsva_sin_acentos(LEFT(COALESCE(descripcion, ''), 50000))), 'C')
            ) STORED
        SQL);

        DB::statement('CREATE INDEX convocatorias_busqueda_gin ON convocatorias USING GIN (busqueda)');

        // Mismo filtro que Convocatoria::scopeVisibles (sin la fecha, que cambia cada día).
        DB::statement(<<<'SQL'
            CREATE INDEX convocatorias_publicadas_cierre_idx ON convocatorias (fecha_cierre)
            WHERE estado IN ('PUBLICADA', 'ACTIVA') AND (tipo IS NULL OR tipo <> 'NO_APLICA')
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS convocatorias_publicadas_cierre_idx');
        DB::statement('DROP INDEX IF EXISTS convocatorias_busqueda_gin');
        DB::statement('ALTER TABLE convocatorias DROP COLUMN IF EXISTS busqueda');
        DB::statement('DROP FUNCTION IF EXISTS itsva_sin_acentos(text)');

        Schema::table('fuentes', function ($table) {
            $table->dropColumn(['huella_listado', 'huella_lectura_completa_en']);
        });

        Schema::table('convocatorias', function ($table) {
            $table->dropColumn('clasificacion_motivo');
        });
    }
};
