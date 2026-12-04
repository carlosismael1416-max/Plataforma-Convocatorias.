<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Proyecto de una propuesta de infraestructura, como lo pide el módulo FAM
 * (equipo y obra) del SISAD del TecNM: hasta 5 por propuesta, priorizados,
 * del rubro OBRA o EQUIPO.
 *
 *  - Etapa 1 (registro de metas): responsable, datos del formulario de obra
 *    o de equipo, costo con IVA, criterios de la SES y matrícula.
 *  - Etapa 2 (integración): introducción, justificación, 2 o 3 objetivos
 *    específicos, especificaciones (Excel y PDF firmado) y documentación
 *    soporte (propiedad del terreno u oficio de espacio).
 */
class ProyectoInfraestructura extends Model
{
    public const MAXIMO_POR_PROPUESTA = 5;

    /** Para equipamiento, el SISAD pide al menos 1 millón antes de impuestos. */
    public const MINIMO_EQUIPO_SIN_IVA = 1_000_000;

    public const IVA = 0.16;

    /** Costo paramétrico de obra 2026 por m², con IVA (referente del TecNM). */
    public const COSTO_M2_REFERENCIA = 18_251;

    /** Límites de caracteres del SISAD (contando espacios). */
    public const LIMITES = [
        'nombre' => 400,
        'tipo_obra_otro' => 400,
        'descripcion' => 1000,
        'uso' => 1000,
        'impacto' => 1000,
        'impacto_negativo' => 1000,
        'introduccion' => 2000,
    ];

    /** Se reparten entre todos los proyectos de la propuesta. */
    public const LIMITE_JUSTIFICACIONES = 10000;

    public const LIMITE_OBJETIVOS = 10000;

    public const RUBROS = [
        'OBRA' => 'Obra',
        'EQUIPO' => 'Equipo',
    ];

    public const TIPOS = [
        'OBRA_NUEVA' => 'Obra nueva',
        'CONTINUIDAD' => 'Continuidad o terminación de obra',
        'EQUIPAMIENTO' => 'Equipamiento (aulas, talleres, laboratorios, centros de información)',
        'ADECUACION' => 'Adecuación, ampliación o mejora de espacios',
        'MANTENIMIENTO' => 'Mantenimiento o rehabilitación',
        'SUSTENTABLE' => 'Sustentabilidad y eficiencia energética',
    ];

    /** Edificaciones del referente de costos 2026 del TecNM, más «Otros». */
    public const TIPOS_OBRA = [
        'UNIDAD_ACADEMICA' => 'Unidad académica departamental',
        'TALLERES_LABORATORIOS' => 'Unidad multifuncional de talleres y laboratorios',
        'LABORATORIO' => 'Laboratorio (bioquímica u otro especializado)',
        'BIBLIOTECA' => 'Biblioteca',
        'CAFETERIA' => 'Cafetería o comedor subsidiado',
        'CENTRO_VINCULACION' => 'Centro de vinculación escuela-empresa',
        'GIMNASIO_AUDITORIO' => 'Gimnasio auditorio',
        'SALA_AUDIOVISUAL' => 'Sala audiovisual',
        'EDIFICIO_ADMINISTRATIVO' => 'Edificio administrativo',
        'SANITARIOS' => 'Baños, sanitarios y vestidores',
        'SERVICIOS_BASICOS' => 'Agua, energía eléctrica o drenaje',
        'SEGURIDAD' => 'Seguridad (barda perimetral, caseta, acceso)',
        'OTROS' => 'Otros',
    ];

    public const ETAPAS_OBRA = [
        'PROYECTO_EJECUTIVO' => 'Con proyecto ejecutivo, sin iniciar',
        'PRIMERA_ETAPA' => 'Primera etapa',
        'ETAPA_POSTERIOR' => 'Segunda etapa o posterior',
        'TERMINACION' => 'Terminación de obra en proceso',
        'REHABILITACION' => 'Rehabilitación o mantenimiento de lo existente',
    ];

    /** Criterios generales de la SES para el FAM 2027. */
    public const CRITERIOS = [
        'CONTINUIDAD' => '1. Continuidad de proyectos en ejecución',
        'MATRICULA' => '2. Ampliación de la matrícula',
        'NECESIDADES_BASICAS' => '3. Reducción de desigualdades: necesidades básicas de infraestructura',
        'ACADEMICA' => '4. Infraestructura académica, innovación e investigación',
        'EFICIENCIA' => '5. Eficiencia y sostenibilidad financiera a largo plazo',
        'SUSTENTABILIDAD' => '6. Sustentabilidad y adaptación climática',
    ];

    /** Documentos de cada proyecto (se guardan como evidencias). */
    public const LAMINAS = [
        'ESPECIFICACIONES_EXCEL' => 'Especificaciones (archivo Excel)',
        'ESPECIFICACIONES_PDF' => 'Especificaciones firmadas y rubricadas por la dirección (PDF)',
        'PROPIEDAD_TERRENO' => 'Documento que acredita que el terreno es propiedad del plantel',
        'OFICIO_ESPACIO' => 'Oficio de la dirección que garantiza el espacio y las instalaciones',
        'FOTOGRAFIAS' => 'Fotografías del estado actual',
        'PLANOS' => 'Planos, croquis o render',
        'COTIZACION' => 'Cotización',
        'SOPORTE' => 'Otro documento soporte',
    ];

    public const LAMINAS_REQUERIDAS = [
        'OBRA' => ['ESPECIFICACIONES_EXCEL', 'ESPECIFICACIONES_PDF', 'PROPIEDAD_TERRENO'],
        'EQUIPO' => ['ESPECIFICACIONES_EXCEL', 'ESPECIFICACIONES_PDF', 'OFICIO_ESPACIO'],
    ];

    /** Tipos de archivo admitidos por documento (el resto: PDF o imagen). */
    public const EXTENSIONES = [
        'ESPECIFICACIONES_EXCEL' => 'xlsx,xls',
        'ESPECIFICACIONES_PDF' => 'pdf',
        'PROPIEDAD_TERRENO' => 'pdf',
        'OFICIO_ESPACIO' => 'pdf',
    ];

    protected $table = 'propuesta_proyectos_infraestructura';

    protected $fillable = [
        'propuesta_id', 'prioridad', 'rubro', 'nombre', 'tipo_proyecto', 'responsable_nombre',
        'responsable_cargo', 'responsable_telefono', 'responsable_correo', 'tipo_obra', 'tipo_obra_otro',
        'etapa_obra', 'descripcion', 'uso', 'impacto', 'impacto_negativo', 'costo_total', 'criterios',
        'matricula', 'incremento_matricula', 'superficie_m2', 'introduccion', 'justificacion',
        'objetivos_especificos',
    ];

    protected function casts(): array
    {
        return [
            'prioridad' => 'integer',
            'costo_total' => 'integer',
            'matricula' => 'integer',
            'incremento_matricula' => 'integer',
            'superficie_m2' => 'decimal:2',
            'criterios' => 'array',
            'objetivos_especificos' => 'array',
        ];
    }

    public function propuesta(): BelongsTo
    {
        return $this->belongsTo(Propuesta::class);
    }

    public function itemsPresupuesto(): HasMany
    {
        return $this->hasMany(PresupuestoItem::class, 'proyecto_infraestructura_id');
    }

    public function actividades(): HasMany
    {
        return $this->hasMany(CronogramaActividad::class, 'proyecto_infraestructura_id');
    }

    public function laminas(): HasMany
    {
        return $this->hasMany(Evidencia::class, 'proyecto_infraestructura_id');
    }

    public function esObra(): bool
    {
        return $this->rubro !== 'EQUIPO';
    }

    public function rubroTexto(): string
    {
        return self::RUBROS[$this->rubro] ?? (string) $this->rubro;
    }

    public function tipoTexto(): string
    {
        return self::TIPOS[$this->tipo_proyecto] ?? (string) $this->tipo_proyecto;
    }

    public function tipoObraTexto(): string
    {
        if ($this->tipo_obra === 'OTROS') {
            return trim((string) $this->tipo_obra_otro) ?: 'Otros';
        }

        return self::TIPOS_OBRA[$this->tipo_obra] ?? '';
    }

    public function etapaObraTexto(): string
    {
        return self::ETAPAS_OBRA[$this->etapa_obra] ?? '';
    }

    /** @return list<string> */
    public function criteriosTexto(): array
    {
        return array_values(array_filter(array_map(
            fn ($clave) => self::CRITERIOS[$clave] ?? null,
            (array) ($this->criterios ?? [])
        )));
    }

    /** @return list<string> Objetivos específicos escritos. */
    public function objetivosEspecificos(): array
    {
        return array_values(array_filter(
            array_map(fn ($o) => trim((string) $o), (array) ($this->objetivos_especificos ?? [])),
            fn (string $o) => $o !== ''
        ));
    }

    /** Lo presupuestado para este proyecto con las partidas del clasificador. */
    public function montoFam(): float
    {
        return (float) $this->itemsPresupuesto->sum(fn (PresupuestoItem $i) => (float) $i->cantidad * (float) $i->precio_unitario);
    }

    /** Lo que se registra en el SISAD: el costo con IVA o, si falta, el presupuesto. */
    public function montoSolicitado(): int
    {
        return $this->costo_total !== null ? (int) $this->costo_total : (int) round($this->montoFam());
    }

    /** Costo de referencia de obra por superficie (costo paramétrico 2026). */
    public function costoReferencia(): ?int
    {
        return $this->superficie_m2 !== null && (float) $this->superficie_m2 > 0
            ? (int) round((float) $this->superficie_m2 * self::COSTO_M2_REFERENCIA)
            : null;
    }

    /** Nombre que el SISAD pide para el PDF de especificaciones. */
    public function nombreEspecificaciones(?string $plantel): string
    {
        // «Instituto Tecnológico Superior de Valladolid» → «IT Superior de Valladolid».
        $corto = preg_replace('/^\s*Instituto\s+Tecnol[oó]gico\s+(de\s+)?/iu', '', (string) $plantel);

        return trim('Prioridad ' . $this->prioridad . ' IT ' . $corto);
    }

    /** @return list<string> Documentos requeridos que aún no tiene. */
    public function laminasFaltantes(): array
    {
        $tiene = $this->laminas->pluck('tipo_lamina')->filter()->unique()->all();

        return array_values(array_diff(self::LAMINAS_REQUERIDAS[$this->esObra() ? 'OBRA' : 'EQUIPO'], $tiene));
    }

    /** @return list<string> Lo que le falta para el registro de metas (Etapa 1). */
    public function faltantesEtapa1(): array
    {
        $vacio = fn ($valor) => trim(strip_tags((string) $valor)) === '';
        $faltan = [];

        foreach ([
            'nombre' => 'nombre',
            'responsable_nombre' => 'nombre del responsable',
            'responsable_cargo' => 'cargo del responsable',
            'responsable_telefono' => 'teléfono del responsable',
            'responsable_correo' => 'correo del responsable',
            'descripcion' => 'descripción',
            'impacto_negativo' => 'impacto negativo',
        ] as $campo => $texto) {
            if ($vacio($this->{$campo})) {
                $faltan[] = $texto;
            }
        }

        if ($this->esObra()) {
            if ($vacio($this->tipo_obra) || ($this->tipo_obra === 'OTROS' && $vacio($this->tipo_obra_otro))) {
                $faltan[] = 'tipo de obra';
            }

            if ($vacio($this->etapa_obra)) {
                $faltan[] = 'etapa de la obra';
            }

            if ($vacio($this->uso)) {
                $faltan[] = 'uso';
            }
        } elseif ($vacio($this->impacto)) {
            $faltan[] = 'impacto que va a tener';
        }

        if (! $this->costo_total) {
            $faltan[] = 'costo total con IVA';
        } elseif (! $this->esObra() && $this->costo_total < self::minimoEquipoConIva()) {
            $faltan[] = 'costo mínimo de equipamiento ($1,000,000 antes de IVA)';
        }

        if (empty($this->criterios)) {
            $faltan[] = 'criterios';
        }

        if ($this->matricula === null) {
            $faltan[] = 'matrícula 2024-2025';
        }

        if ($this->incremento_matricula === null) {
            $faltan[] = 'incremento de matrícula';
        }

        return $faltan;
    }

    /** @return list<string> Lo que le falta para la integración del proyecto (Etapa 2). */
    public function faltantesEtapa2(): array
    {
        $faltan = [];

        if (trim((string) $this->introduccion) === '') {
            $faltan[] = 'introducción del proyecto';
        }

        if (trim((string) $this->justificacion) === '') {
            $faltan[] = 'justificación';
        }

        $objetivos = count($this->objetivosEspecificos());

        if ($objetivos < 2 || $objetivos > 3) {
            $faltan[] = '2 o 3 objetivos específicos';
        }

        foreach ($this->laminasFaltantes() as $documento) {
            $faltan[] = mb_strtolower(self::LAMINAS[$documento]);
        }

        return $faltan;
    }

    /** ¿Tiene todo lo que piden las dos etapas del SISAD? */
    public function completo(): bool
    {
        return $this->faltantesEtapa1() === [] && $this->faltantesEtapa2() === [];
    }

    public static function minimoEquipoConIva(): int
    {
        return (int) round(self::MINIMO_EQUIPO_SIN_IVA * (1 + self::IVA));
    }
}
