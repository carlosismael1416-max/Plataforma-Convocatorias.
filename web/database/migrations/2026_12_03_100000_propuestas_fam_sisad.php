<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La propuesta de infraestructura sigue el módulo FAM del SISAD del TecNM
 * (manuales de octubre de 2026):
 *
 *  - Etapa 1 «Registro de metas»: por proyecto, rubro (obra o equipo), datos
 *    del responsable, costo total con IVA sin decimales, criterios de la SES,
 *    uso o impacto, impacto negativo y matrícula; más el oficio de solicitud
 *    firmado por la dirección.
 *  - Etapa 2 «Integración de proyecto»: número de oficio, introducción,
 *    diagnóstico, justificación, objetivos (general y 2 o 3 específicos por
 *    proyecto), especificaciones, conclusión y documentación soporte.
 *
 * Se quitan los campos de la guía DGESUI anterior que el SISAD no pide
 * (ubicación, beneficiarios por sexo, fechas, otros fondos…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('propuesta_proyectos_infraestructura', function (Blueprint $table) {
            // OBRA o EQUIPO.
            $table->string('rubro', 10)->default('OBRA')->after('prioridad');
            // El SISAD admite hasta 400 caracteres en el nombre del equipamiento.
            $table->string('nombre', 400)->change();
            $table->string('responsable_nombre', 200)->nullable();
            $table->string('responsable_cargo', 200)->nullable();
            $table->string('responsable_telefono', 20)->nullable();
            $table->string('responsable_correo', 150)->nullable();
            // Solo obra.
            $table->string('tipo_obra', 60)->nullable();
            $table->string('tipo_obra_otro', 400)->nullable();
            $table->string('etapa_obra', 40)->nullable();
            $table->text('uso')->nullable();
            // Monto con IVA, en pesos y sin decimales (así lo pide el SISAD).
            $table->unsignedBigInteger('costo_total')->nullable();
            $table->jsonb('criterios')->nullable();
            $table->text('impacto_negativo')->nullable();
            $table->unsignedInteger('matricula')->nullable();
            $table->unsignedInteger('incremento_matricula')->nullable();
            // Etapa 2.
            $table->text('introduccion')->nullable();
            $table->jsonb('objetivos_especificos')->nullable();

            $table->dropColumn([
                'objetivo', 'campus', 'municipio', 'coordenadas', 'alumnos_mujeres', 'alumnos_hombres',
                'personal_academico', 'fecha_inicio', 'fecha_fin', 'monto_otros_fondos', 'financiamiento_previo',
            ]);
        });

        Schema::table('propuestas', function (Blueprint $table) {
            $table->string('fam_plantel', 200)->nullable();
            $table->string('fam_director', 200)->nullable();
            $table->string('fam_numero_oficio', 50)->nullable();
            $table->text('fam_introduccion')->nullable();
            $table->text('fam_objetivo_general')->nullable();
            $table->text('fam_conclusion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('propuestas', function (Blueprint $table) {
            $table->dropColumn([
                'fam_plantel', 'fam_director', 'fam_numero_oficio', 'fam_introduccion',
                'fam_objetivo_general', 'fam_conclusion',
            ]);
        });

        Schema::table('propuesta_proyectos_infraestructura', function (Blueprint $table) {
            $table->dropColumn([
                'rubro', 'responsable_nombre', 'responsable_cargo', 'responsable_telefono', 'responsable_correo',
                'tipo_obra', 'tipo_obra_otro', 'etapa_obra', 'uso', 'costo_total', 'criterios',
                'impacto_negativo', 'matricula', 'incremento_matricula', 'introduccion', 'objetivos_especificos',
            ]);

            $table->string('nombre', 300)->change();
            $table->text('objetivo')->nullable();
            $table->string('campus', 255)->nullable();
            $table->string('municipio', 150)->nullable();
            $table->string('coordenadas', 80)->nullable();
            $table->unsignedInteger('alumnos_mujeres')->nullable();
            $table->unsignedInteger('alumnos_hombres')->nullable();
            $table->unsignedInteger('personal_academico')->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->decimal('monto_otros_fondos', 14, 2)->nullable();
            $table->text('financiamiento_previo')->nullable();
        });
    }
};
