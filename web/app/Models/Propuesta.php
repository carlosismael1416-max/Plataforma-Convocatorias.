<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Propuesta extends Model
{
    use RegistraActividad;

    protected $table = 'propuestas';

    protected $fillable = [
        'user_id',
        'convocatoria_id',
        'propuesta_base_id',
        'tipo',
        'titulo',
        'resumen',
        'justificacion',
        'metodologia',
        'impacto_esperado',
        'diagnostico',
        'fam_plantel',
        'fam_director',
        'fam_numero_oficio',
        'fam_introduccion',
        'fam_objetivo_general',
        'fam_conclusion',
        'estado',
        'version',
        'fecha_envio',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'fecha_envio' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    public function propuestaBase(): BelongsTo
    {
        return $this->belongsTo(PropuestaBase::class);
    }

    public function objetivos(): HasMany
    {
        return $this->hasMany(PropuestaObjetivo::class)
            ->orderBy('orden');
    }

    public function requisitos(): HasMany
    {
        return $this->hasMany(PropuestaRequisito::class);
    }

    public function itemsPresupuesto(): HasMany
    {
        return $this->hasMany(PresupuestoItem::class);
    }

    public function cotizaciones(): HasMany
    {
        return $this->hasMany(Cotizacion::class);
    }

    public function actividadesCronograma(): HasMany
    {
        return $this->hasMany(CronogramaActividad::class)
            ->orderBy('orden');
    }

    public function revisiones(): HasMany
    {
        return $this->hasMany(PropuestaRevision::class)
            ->latest()
            ->latest('id');
    }

    public const TIPOS = [
        'INVESTIGACION' => 'Proyecto de investigación',
        'INFRAESTRUCTURA' => 'Infraestructura (FAM)',
    ];

    public function esInfraestructura(): bool
    {
        return $this->tipo === 'INFRAESTRUCTURA';
    }

    /** Proyectos de una propuesta de infraestructura, por prioridad. */
    public function proyectosInfraestructura(): HasMany
    {
        return $this->hasMany(ProyectoInfraestructura::class)
            ->orderBy('prioridad');
    }

    /** Oficio de solicitud firmado por la dirección (Etapa 1 del SISAD). */
    public function oficioSolicitud(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Evidencia::class)
            ->where('tipo_lamina', self::OFICIO_SOLICITUD)
            ->whereNull('proyecto_infraestructura_id')
            ->latestOfMany();
    }

    public const OFICIO_SOLICITUD = 'OFICIO_SOLICITUD';

    /** Límites de la Etapa 2 del SISAD (caracteres con espacios). */
    public const LIMITES_FAM = [
        'fam_introduccion' => 2000,
        'diagnostico' => 10000,
        'fam_objetivo_general' => 10000,
        'fam_conclusion' => 10000,
    ];

    /** @return list<string> Lo que falta de la propuesta FAM (sin contar cada proyecto). */
    public function faltantesFam(): array
    {
        $vacio = fn ($valor) => \App\Support\TextoEnriquecido::texto($valor) === '';
        $faltan = [];

        foreach ([
            'fam_plantel' => 'nombre del plantel',
            'fam_director' => 'nombre de la dirección',
            'fam_numero_oficio' => 'número de oficio',
            'fam_introduccion' => 'introducción general',
            'diagnostico' => 'diagnóstico institucional',
            'fam_objetivo_general' => 'objetivo general',
            'fam_conclusion' => 'conclusión',
        ] as $campo => $texto) {
            if ($vacio($this->{$campo})) {
                $faltan[] = $texto;
            }
        }

        if (! $this->oficioSolicitud()->exists()) {
            $faltan[] = 'oficio de solicitud firmado (PDF)';
        }

        return $faltan;
    }

    public function entregables(): HasMany
    {
        return $this->hasMany(PropuestaEntregable::class);
    }

    protected function accionActividad(): array
    {
        return ['PROPUESTA', 'la propuesta'];
    }

    protected function nombreActividad(): string
    {
        return (string) $this->titulo;
    }
}
